<?php

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Support\Ai\FinancialTools\FinancialToolRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    Carbon::setTestNow(Carbon::create(2026, 11, 20, 10, 0, 0, 'Asia/Jakarta'));

    $this->registry = app(FinancialToolRegistry::class);
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();

    config([
        'ai.provider' => 'gemini',
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-trends-test',
        'ai.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        'ai.max_context_messages' => 20,
        'ai.rate_limit_per_minute' => 20,
        'ai.tool_calling.max_rounds' => 3,
        'ai.tool_calling.max_calls' => 5,
    ]);

    Http::preventStrayRequests();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Data tren Juni–November 2026 dengan seluruh pengeluaran pada hari Rabu.
 *
 * @return array<string, mixed>
 */
function stSeedTrends(User $user): array
{
    $wallet = $user->wallets()->create([
        'name' => 'Dompet Utama', 'type' => 'cash', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $otherWallet = $user->wallets()->create([
        'name' => 'Bank', 'type' => 'bank', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'bank', 'is_active' => true,
    ]);
    $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);
    $salary = $user->categories()->create(['name' => 'Gaji', 'type' => 'income', 'icon_key' => 'salary']);

    foreach ([
        ['2026-06-10', 100000],
        ['2026-07-01', 200000],
        ['2026-08-05', 300000],
        ['2026-09-02', 400000],
        ['2026-10-07', 500000],
        ['2026-11-04', 50000],
    ] as [$date, $amount]) {
        $user->transactions()->create([
            'wallet_id' => $wallet->id, 'category_id' => $food->id, 'type' => 'expense',
            'amount' => $amount, 'transaction_date' => $date, 'notes' => 'Pengeluaran '.$date,
        ]);
    }

    foreach (['2026-06-01', '2026-07-01', '2026-08-03', '2026-09-01', '2026-10-01', '2026-11-01'] as $date) {
        $user->transactions()->create([
            'wallet_id' => $wallet->id, 'category_id' => $salary->id, 'type' => 'income',
            'amount' => 1000000, 'transaction_date' => $date, 'notes' => 'Gaji '.$date,
        ]);
    }

    $deleted = $user->transactions()->create([
        'wallet_id' => $wallet->id, 'category_id' => $food->id, 'type' => 'expense',
        'amount' => 999000, 'transaction_date' => '2026-10-08', 'notes' => 'Dihapus',
    ]);
    $deleted->delete();

    $user->transfers()->create([
        'source_wallet_id' => $wallet->id, 'destination_wallet_id' => $otherWallet->id,
        'amount' => 300000, 'transfer_date' => '2026-10-09', 'notes' => 'Pindah dana',
    ]);

    return compact('wallet', 'otherWallet', 'food', 'salary');
}

function stSeedOtherUserTrends(User $user): void
{
    $wallet = $user->wallets()->create([
        'name' => 'Dompet Lain', 'type' => 'cash', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $category = $user->categories()->create(['name' => 'Lain', 'type' => 'expense', 'icon_key' => 'other']);

    foreach (['2026-06-10', '2026-07-01', '2026-08-05', '2026-09-02', '2026-10-07', '2026-11-04'] as $date) {
        $user->transactions()->create([
            'wallet_id' => $wallet->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => 888888, 'transaction_date' => $date, 'notes' => 'Data pengguna lain',
        ]);
    }
}

function stGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-trends-test:generateContent';
}

function stConversationFor(User $user): AiConversation
{
    return $user->aiConversations()->create(['title' => 'Percakapan tren']);
}

/**
 * @return array<string, mixed>
 */
function stFunctionCallResponse(array $calls): array
{
    return [
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => array_map(fn (array $call) => ['functionCall' => $call], $calls),
            ],
        ]],
        'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5, 'totalTokenCount' => 15],
    ];
}

/**
 * @return array<string, mixed>
 */
function stTextResponse(string $text): array
{
    return [
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => [['text' => $text]],
            ],
        ]],
        'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5, 'totalTokenCount' => 15],
    ];
}

/**
 * @param  list<array<string, mixed>>  $responses
 * @return ArrayObject<int, ClientRequest>
 */
function stFakeGemini(array $responses): ArrayObject
{
    $url = stGeminiUrl();
    $captured = new ArrayObject;

    Http::fake(function (ClientRequest $request) use ($captured, $responses, $url) {
        $index = $captured->count();
        $captured->append($request);

        if ($request->url() !== $url) {
            return Http::response(['error' => ['message' => 'unexpected request']], 500);
        }

        return Http::response($responses[$index] ?? $responses[array_key_last($responses)]);
    });

    return $captured;
}

/**
 * @return list<array<string, mixed>>
 */
function stFunctionResponses(ClientRequest $request): array
{
    $collected = [];

    foreach (($request->data()['contents'] ?? []) as $content) {
        foreach (($content['parts'] ?? []) as $part) {
            if (is_array($part) && is_array($part['functionResponse'] ?? null)) {
                $collected[] = $part['functionResponse'];
            }
        }
    }

    return $collected;
}

/**
 * @return array<string, mixed>
 */
function stInsightFromResponse(mixed $response): array
{
    $insight = $response->json('data.assistant_message.metadata.insight');

    expect($insight)->toBeArray();

    return $insight;
}

it('mengembalikan tren pemasukan dan pengeluaran enam bulan dengan periode Asia/Jakarta', function () {
    stSeedTrends($this->user);

    $result = $this->registry->execute($this->user, 'get_spending_trends', []);

    expect($result['months'])->toBe(6)
        ->and($result['timezone'])->toBe('Asia/Jakarta')
        ->and($result['period'])->toBe([
            'key' => 'last_6_months',
            'label' => 'Tren 6 bulan terakhir',
            'from' => '2026-06-01',
            'to' => '2026-11-30',
        ])
        ->and($result['has_data'])->toBeTrue()
        ->and($result['monthly'])->toHaveCount(6)
        ->and(array_column($result['monthly'], 'month'))->toBe([
            '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11',
        ])
        ->and(array_column($result['monthly'], 'income'))->toBe(array_fill(0, 6, 1000000))
        ->and(array_column($result['monthly'], 'expense'))->toBe([
            100000, 200000, 300000, 400000, 500000, 50000,
        ])
        ->and($result['monthly'][5]['is_partial'])->toBeTrue()
        ->and($result['partial_months'])->toBe(['2026-11']);
});

it('menandai bulan berjalan parsial dan mengecualikannya dari rata-rata serta bulan tertinggi', function () {
    stSeedTrends($this->user);

    $result = $this->registry->execute($this->user, 'get_spending_trends', ['months' => 3]);

    expect($result['partial_months'])->toBe(['2026-11'])
        ->and($result['monthly'])->toHaveCount(3)
        ->and(array_column($result['monthly'], 'month'))->toBe(['2026-09', '2026-10', '2026-11'])
        ->and($result['monthly'][2]['is_partial'])->toBeTrue()
        ->and($result['average_expense'])->toBe(450000)
        ->and($result['highest_expense_month'])->toBe(['month' => '2026-10', 'expense' => 500000])
        ->and($result['lowest_expense_month'])->toBe(['month' => '2026-09', 'expense' => 400000]);
});

it('menghitung rata-rata hanya dari bulan lengkap dengan pengeluaran sesuai ReportService', function () {
    $wallet = $this->user->wallets()->create([
        'name' => 'Dompet', 'type' => 'cash', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $category = $this->user->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);

    foreach ([
        ['2026-06-10', 100000],
        ['2026-08-05', 300000],
        ['2026-10-07', 500000],
        ['2026-11-04', 700000],
    ] as [$date, $amount]) {
        $this->user->transactions()->create([
            'wallet_id' => $wallet->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => $amount, 'transaction_date' => $date, 'notes' => 'Pengeluaran '.$date,
        ]);
    }

    $result = $this->registry->execute($this->user, 'get_spending_trends', []);

    // Juni, Agustus, dan Oktober saja: Juli/September nol dan November parsial.
    expect($result['average_expense'])->toBe(300000)
        ->and($result['highest_expense_month'])->toBe(['month' => '2026-10', 'expense' => 500000])
        ->and($result['lowest_expense_month'])->toBe(['month' => '2026-06', 'expense' => 100000])
        ->and($result['month_over_month_change_percent'])->toBeNull();
});

it('mengembalikan bulan tertinggi, terendah, dan perubahan antarbulan dari bulan lengkap', function () {
    stSeedTrends($this->user);

    $result = $this->registry->execute($this->user, 'get_spending_trends', []);

    expect($result['highest_expense_month'])->toBe(['month' => '2026-10', 'expense' => 500000])
        ->and($result['lowest_expense_month'])->toBe(['month' => '2026-06', 'expense' => 100000])
        // Oktober (bulan lengkap terakhir) dibanding September, bukan November parsial.
        ->and($result['month_over_month_change_percent'])->toBe(25);
});

it('mengembalikan pola pengeluaran per hari dalam seminggu bila data tersedia', function () {
    stSeedTrends($this->user);

    $result = $this->registry->execute($this->user, 'get_spending_trends', []);

    $weekday = collect($result['weekday_pattern'])->keyBy('key');

    expect($result['weekday_pattern_has_data'])->toBeTrue()
        ->and($result['weekday_pattern'])->toHaveCount(7)
        ->and($weekday['wednesday']['iso_weekday'])->toBe(3)
        ->and($weekday['wednesday']['total'])->toBe(1550000)
        ->and($weekday['wednesday']['count'])->toBe(6)
        ->and($weekday['wednesday']['average_per_occurrence'])->toBe(62000)
        ->and($weekday['monday']['total'])->toBe(0);
});

it('mengembalikan hasil kosong yang aman untuk pengguna tanpa transaksi', function () {
    $result = $this->registry->execute($this->user, 'get_spending_trends', ['months' => 3]);

    expect($result['has_data'])->toBeFalse()
        ->and($result['monthly'])->toHaveCount(3)
        ->and(array_column($result['monthly'], 'expense'))->toBe([0, 0, 0])
        ->and(array_column($result['monthly'], 'income'))->toBe([0, 0, 0])
        ->and($result['monthly'][2]['is_partial'])->toBeTrue()
        ->and($result['average_expense'])->toBeNull()
        ->and($result['highest_expense_month'])->toBeNull()
        ->and($result['lowest_expense_month'])->toBeNull()
        ->and($result['month_over_month_change_percent'])->toBeNull()
        ->and($result['partial_months'])->toBe(['2026-11'])
        ->and($result['weekday_pattern_has_data'])->toBeFalse()
        ->and($result['weekday_pattern'])->toBe([]);
});

it('mengisolasi data tren antar pengguna', function () {
    stSeedTrends($this->user);
    stSeedOtherUserTrends($this->other);

    $result = $this->registry->execute($this->user, 'get_spending_trends', []);

    expect(array_column($result['monthly'], 'expense'))->toBe([
        100000, 200000, 300000, 400000, 500000, 50000,
    ])->and($result['average_expense'])->toBe(300000);

    $weekday = collect($result['weekday_pattern'])->firstWhere('key', 'wednesday');
    expect($weekday['total'])->toBe(1550000)
        ->and(json_encode($result))->not->toContain('888888');
});

it('menolak jumlah bulan yang tidak valid dan parameter di luar skema', function () {
    foreach ([
        ['months' => 2],
        ['months' => 13],
        ['months' => 0],
        ['months' => 6.5],
        ['months' => 'enam'],
        ['user_id' => 99],
    ] as $input) {
        expect(fn () => $this->registry->execute($this->user, 'get_spending_trends', $input))
            ->toThrow(FinancialToolException::class);
    }

    $valid = $this->registry->execute($this->user, 'get_spending_trends', ['months' => 12]);
    expect($valid['monthly'])->toHaveCount(12)
        ->and($valid['months'])->toBe(12);
});

it('tidak merusak lima financial tool sebelumnya', function () {
    stSeedTrends($this->user);

    $summary = $this->registry->execute($this->user, 'get_financial_summary', ['period' => 'current_month']);
    $categories = $this->registry->execute($this->user, 'get_category_breakdown', ['period' => 'current_month']);
    $wallets = $this->registry->execute($this->user, 'get_wallet_activity', ['period' => 'current_month']);
    $largest = $this->registry->execute($this->user, 'get_largest_expense', ['period' => 'current_month']);
    $recent = $this->registry->execute($this->user, 'get_recent_transactions', [
        'period' => 'current_month', 'limit' => 5,
    ]);

    expect($this->registry->names())->toHaveCount(8)
        ->and($summary['income'])->toBe(1000000)
        ->and($summary['expense'])->toBe(50000)
        ->and($summary['transaction_count'])->toBe(2)
        ->and($categories['top_by_amount']['name'])->toBe('Makan')
        ->and($categories['top_by_amount']['amount'])->toBe(50000)
        ->and($wallets['has_data'])->toBeTrue()
        ->and($largest['largest_expense']['amount'])->toBe(50000)
        ->and($recent['has_data'])->toBeTrue()
        ->and($recent['transactions'])->toHaveCount(2);
});

it('memanggil get_spending_trends saat pengguna bertanya tren pengeluaran', function () {
    stSeedTrends($this->user);
    $conversation = stConversationFor($this->user);

    $requests = stFakeGemini([
        stFunctionCallResponse([
            ['name' => 'get_spending_trends', 'args' => ['months' => 6], 'id' => 'call-trend'],
        ]),
        stTextResponse('Pengeluaranmu cenderung naik sampai Oktober, lalu November masih berjalan.'),
    ]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Bagaimana tren pengeluaran saya 6 bulan terakhir?',
    ])->assertOk();

    $declarations = array_column($requests[0]->data()['tools'][0]['functionDeclarations'], 'name');
    expect($declarations)->toContain('get_spending_trends');

    $functionResponses = stFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['name'])->toBe('get_spending_trends')
        ->and($functionResponses[0]['id'])->toBe('call-trend')
        ->and($functionResponses[0]['response']['result']['months'])->toBe(6)
        ->and($functionResponses[0]['response']['result']['average_expense'])->toBe(300000)
        ->and($functionResponses[0]['response']['result']['monthly'])->toHaveCount(6)
        ->and($functionResponses[0]['response']['result']['partial_months'])->toBe(['2026-11']);
});

it('menyimpan insight spending trends dari hasil tool, bukan angka dari teks model', function () {
    stSeedTrends($this->user);
    $conversation = stConversationFor($this->user);

    stFakeGemini([
        stFunctionCallResponse([
            ['name' => 'get_spending_trends', 'args' => ['months' => 6], 'id' => 'call-trend'],
        ]),
        stTextResponse('Menurutku rata-rata pengeluaranmu sekitar Rp9.999.999 per bulan.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Bagaimana tren pengeluaran saya?',
    ])->assertOk();

    $insight = stInsightFromResponse($response);

    expect($insight['version'])->toBe(1)
        ->and($insight['type'])->toBe('spending_trends')
        ->and($insight['facts_origin'])->toBe('backend_financial_tools')
        ->and($insight['source_tools'])->toBe(['get_spending_trends'])
        ->and($insight['record_count'])->toBeNull()
        ->and($insight['has_data'])->toBeTrue()
        ->and($insight['period']['from'])->toBe('2026-06-01')
        ->and($insight['period']['to'])->toBe('2026-11-30')
        ->and($insight['interpretation'])->toBe('Menurutku rata-rata pengeluaranmu sekitar Rp9.999.999 per bulan.');

    $metrics = collect($insight['metrics'])->keyBy('key');
    expect($metrics['average_monthly_expense']['amount'])->toBe(300000)
        ->and($metrics['highest_expense_month']['amount'])->toBe(500000)
        ->and($metrics['highest_expense_month']['month'])->toBe('2026-10')
        ->and($metrics['lowest_expense_month']['amount'])->toBe(100000)
        ->and($metrics['lowest_expense_month']['month'])->toBe('2026-06')
        ->and($metrics['average_monthly_expense']['currency'])->toBe('IDR');

    expect($insight['series'])->toHaveCount(1);
    $series = $insight['series'][0];

    expect($series['source_tool'])->toBe('get_spending_trends')
        ->and($series['period']['from'])->toBe('2026-06-01')
        ->and($series['monthly'])->toHaveCount(6)
        ->and($series['monthly'][5]['is_partial'])->toBeTrue()
        ->and($series['partial_months'])->toBe(['2026-11'])
        ->and((float) $series['month_over_month_change_percent'])->toBe(25.0)
        ->and($series['weekday_pattern'])->toHaveCount(7);

    $wednesday = collect($series['weekday_pattern'])->firstWhere('key', 'wednesday');
    expect($wednesday['total'])->toBe(1550000)
        ->and($wednesday['count'])->toBe(6)
        ->and($wednesday['average_per_occurrence'])->toBe(62000);

    // Fakta tool tidak tercemar angka karangan model.
    expect(json_encode($insight))->not->toContain('9999999');

    $encoded = json_encode($insight);
    expect($encoded)->not->toContain('transaction_id')
        ->and($encoded)->not->toContain('category_id')
        ->and($encoded)->not->toContain('wallet_id');

    $stored = $conversation->refresh()->messages()
        ->where('role', AiMessage::ROLE_ASSISTANT)
        ->firstOrFail();
    expect($stored->metadata['insight']['type'] ?? null)->toBe('spending_trends');
});

it('menggabungkan insight spending trends dengan sumber dan periode lain', function () {
    stSeedTrends($this->user);
    $conversation = stConversationFor($this->user);

    stFakeGemini([
        stFunctionCallResponse([
            ['name' => 'get_spending_trends', 'args' => ['months' => 6], 'id' => 'call-trend'],
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-summary'],
        ]),
        stTextResponse('Tren enam bulan dan ringkasan November sudah siap.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Bandingkan tren enam bulan dengan kondisi bulan ini.',
    ])->assertOk();

    $insight = stInsightFromResponse($response);

    expect($insight['type'])->toBe('combined')
        ->and($insight['source_tools'])->toBe(['get_spending_trends', 'get_financial_summary'])
        ->and($insight['record_count'])->toBeNull()
        ->and($insight['sources'])->toHaveCount(2)
        ->and($insight['series'])->toHaveCount(1)
        ->and($insight['series'][0]['period']['from'])->toBe('2026-06-01')
        ->and($insight['period']['from'])->toBe('2026-06-01');

    $trendsSource = collect($insight['sources'])->firstWhere('tool', 'get_spending_trends');
    $summarySource = collect($insight['sources'])->firstWhere('tool', 'get_financial_summary');

    expect($trendsSource['insight_type'])->toBe('spending_trends')
        ->and($trendsSource['period']['from'])->toBe('2026-06-01')
        ->and($summarySource['insight_type'])->toBe('financial_summary')
        ->and($summarySource['period']['from'])->toBe('2026-11-01');

    $metrics = collect($insight['metrics'])->keyBy('key');
    expect($metrics['average_monthly_expense']['amount'])->toBe(300000)
        ->and($metrics['income']['amount'])->toBe(1000000)
        ->and($metrics['expense']['amount'])->toBe(50000);
});

it('mengembalikan insight yang sama pada retry idempoten tanpa memanggil provider lagi', function () {
    stSeedTrends($this->user);
    $conversation = stConversationFor($this->user);

    stFakeGemini([
        stFunctionCallResponse([
            ['name' => 'get_spending_trends', 'args' => ['months' => 6], 'id' => 'call-trend'],
        ]),
        stTextResponse('Tren pengeluaranmu sudah siap.'),
    ]);

    $first = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Bagaimana tren pengeluaran saya?',
        'client_message_id' => 'trends-retry-001',
    ])->assertOk();

    $second = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Bagaimana tren pengeluaran saya?',
        'client_message_id' => 'trends-retry-001',
    ])->assertOk();

    expect($second->json('data.assistant_message.id'))->toBe($first->json('data.assistant_message.id'))
        ->and($second->json('data.assistant_message.metadata.insight.type'))->toBe('spending_trends')
        ->and($conversation->messages()->count())->toBe(2);

    // Satu putaran tool + satu jawaban final, tidak diulang pada retry.
    Http::assertSentCount(2);
});
