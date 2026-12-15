<?php

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    Carbon::setTestNow(Carbon::create(2026, 11, 20, 10, 0, 0, 'Asia/Jakarta'));

    $this->user = User::factory()->create();
    $this->other = User::factory()->create();

    config([
        'ai.provider' => 'gemini',
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-insight-test',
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

function siGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-insight-test:generateContent';
}

function siConversationFor(User $user): AiConversation
{
    return $user->aiConversations()->create(['title' => 'Percakapan baru']);
}

/**
 * Data pengguna: pemasukan 5.000.000 dan pengeluaran 150.000 pada November 2026.
 */
function siSeedUserData(User $user): void
{
    $wallet = $user->wallets()->create([
        'name' => 'Dompet Utama', 'type' => 'cash', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);
    $salary = $user->categories()->create(['name' => 'Gaji', 'type' => 'income', 'icon_key' => 'salary']);

    $user->transactions()->create([
        'wallet_id' => $wallet->id, 'category_id' => $salary->id, 'type' => 'income',
        'amount' => 5000000, 'transaction_date' => '2026-11-01', 'notes' => 'Gaji November',
    ]);
    $user->transactions()->create([
        'wallet_id' => $wallet->id, 'category_id' => $food->id, 'type' => 'expense',
        'amount' => 150000, 'transaction_date' => '2026-11-05', 'notes' => 'Makan Siang',
    ]);
}

/**
 * @return array<string, mixed>
 */
function siFunctionCallResponse(array $calls): array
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
function siTextResponse(string $text): array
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
 */
function siFakeGemini(array $responses): void
{
    $url = siGeminiUrl();
    $index = 0;

    Http::fake(function (ClientRequest $request) use (&$index, $responses, $url) {
        if ($request->url() !== $url) {
            return Http::response(['error' => ['message' => 'unexpected request']], 500);
        }

        return Http::response($responses[$index++] ?? $responses[array_key_last($responses)]);
    });
}

/**
 * @return array<string, mixed>
 */
function siInsightFromResponse(mixed $response): array
{
    $insight = $response->json('data.assistant_message.metadata.insight');

    expect($insight)->toBeArray();

    return $insight;
}

it('menyimpan insight terstruktur dari hasil financial tool, bukan dari teks model', function () {
    siSeedUserData($this->user);
    $conversation = siConversationFor($this->user);

    // Teks model sengaja memuat angka karangan. Angka insight harus tetap dari tool.
    siFakeGemini([
        siFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        siTextResponse('Menurutku pengeluaranmu sekitar Rp9.999.999 bulan ini.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya bulan ini?',
    ])->assertOk();

    $insight = siInsightFromResponse($response);

    expect($insight['version'])->toBe(1)
        ->and($insight['type'])->toBe('financial_summary')
        ->and($insight['facts_origin'])->toBe('backend_financial_tools')
        ->and($insight['source_tools'])->toBe(['get_financial_summary'])
        ->and($insight['record_count'])->toBe(2)
        ->and($insight['has_data'])->toBeTrue()
        ->and($insight['period']['from'])->toBe('2026-11-01')
        ->and($insight['period']['to'])->toBe('2026-11-30')
        ->and($insight['interpretation'])->toBe('Menurutku pengeluaranmu sekitar Rp9.999.999 bulan ini.');

    // Metrik berasal dari ReportService: income 5.000.000, expense 150.000, net 4.850.000.
    $metrics = collect($insight['metrics'])->keyBy('key');
    expect($metrics['income']['amount'])->toBe(5000000)
        ->and($metrics['expense']['amount'])->toBe(150000)
        ->and($metrics['net']['amount'])->toBe(4850000)
        ->and($metrics['expense']['currency'])->toBe('IDR');

    // Fakta tool tidak tercemar angka karangan model.
    expect(json_encode($insight))->not->toContain('9999999');

    // Insight juga tersimpan persisten di metadata pesan asisten.
    $stored = $conversation->refresh()->messages()
        ->where('role', AiMessage::ROLE_ASSISTANT)
        ->firstOrFail();
    expect($stored->metadata['insight']['type'] ?? null)->toBe('financial_summary')
        ->and($stored->metadata['insight']['metrics'][1]['amount'] ?? null)->toBe(150000);
});

it('tidak menambahkan insight pada respons teks biasa tanpa tool', function () {
    $conversation = siConversationFor($this->user);
    siFakeGemini([siTextResponse('Halo! Aku siap membantu soal keuanganmu.')]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Halo! Aku siap membantu soal keuanganmu.')
        ->assertJsonPath('data.assistant_message.metadata.provider', 'gemini');

    $metadata = $response->json('data.assistant_message.metadata');

    expect(array_key_exists('insight', $metadata))->toBeFalse()
        ->and($conversation->refresh()->messages()->count())->toBe(2);
});

it('menggabungkan beberapa tool menjadi insight combined tanpa ID internal', function () {
    siSeedUserData($this->user);
    $conversation = siConversationFor($this->user);

    siFakeGemini([
        siFunctionCallResponse([
            ['name' => 'get_category_breakdown', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
            ['name' => 'get_recent_transactions', 'args' => ['period' => 'current_month', 'limit' => 5], 'id' => 'call-2'],
        ]),
        siTextResponse('Pengeluaran terbesarmu ada di kategori Makan.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Rincikan pengeluaran saya bulan ini.',
    ])->assertOk();

    $insight = siInsightFromResponse($response);

    expect($insight['type'])->toBe('combined')
        ->and($insight['source_tools'])->toBe(['get_category_breakdown', 'get_recent_transactions'])
        ->and($insight['record_count'])->toBeNull()
        ->and($insight['sources'])->toHaveCount(2)
        ->and($insight['interpretation'])->toBe('Pengeluaran terbesarmu ada di kategori Makan.');

    $categorySource = collect($insight['sources'])->firstWhere('tool', 'get_category_breakdown');
    expect($categorySource['breakdown'][0]['kind'])->toBe('category')
        ->and($categorySource['breakdown'][0]['label'])->toBe('Makan')
        ->and($categorySource['breakdown'][0]['amount'])->toBe(150000)
        ->and($categorySource['breakdown'][0]['count'])->toBe(1)
        ->and($categorySource['record_count'])->toBe(1);

    $recentSource = collect($insight['sources'])->firstWhere('tool', 'get_recent_transactions');
    expect($recentSource['references'])->toHaveCount(2)
        ->and($recentSource['references'][0]['type'])->toBe('transaction')
        ->and($recentSource['references'][0]['category'])->toBeString()
        ->and($recentSource['references'][0]['wallet'])->toBeString();

    // Tidak ada ID database internal yang bocor ke kontrak publik.
    $encoded = json_encode($insight);
    expect($encoded)->not->toContain('transaction_id')
        ->and($encoded)->not->toContain('category_id')
        ->and($encoded)->not->toContain('wallet_id');
});

it('menghasilkan insight kosong yang aman saat pengguna belum punya data', function () {
    $conversation = siConversationFor($this->user);

    siFakeGemini([
        siFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        siTextResponse('Belum ada transaksi bulan ini.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya bulan ini?',
    ])->assertOk();

    $insight = siInsightFromResponse($response);

    expect($insight['type'])->toBe('financial_summary')
        ->and($insight['has_data'])->toBeFalse()
        ->and($insight['record_count'])->toBe(0)
        ->and($insight['references'])->toBe([])
        ->and($insight['breakdown'])->toBe([]);

    $metrics = collect($insight['metrics'])->keyBy('key');
    expect($metrics['income']['amount'])->toBe(0)
        ->and($metrics['expense']['amount'])->toBe(0)
        ->and($metrics['net']['amount'])->toBe(0);
});

it('tidak membocorkan data pengguna lain ke dalam insight', function () {
    siSeedUserData($this->user);

    $otherWallet = $this->other->wallets()->create([
        'name' => 'Dompet Lain', 'type' => 'cash', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $otherCategory = $this->other->categories()->create(['name' => 'Lain', 'type' => 'expense', 'icon_key' => 'other']);
    $this->other->transactions()->create([
        'wallet_id' => $otherWallet->id, 'category_id' => $otherCategory->id, 'type' => 'expense',
        'amount' => 888888, 'transaction_date' => '2026-11-05', 'notes' => 'Belanja Pengguna Lain',
    ]);

    $conversation = siConversationFor($this->user);

    siFakeGemini([
        siFunctionCallResponse([
            ['name' => 'get_largest_expense', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        siTextResponse('Pengeluaran terbesarmu Rp150.000.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Apa pengeluaran terbesar saya?',
    ])->assertOk();

    $insight = siInsightFromResponse($response);

    expect($insight['type'])->toBe('largest_expense')
        ->and($insight['metrics'][0]['amount'])->toBe(150000)
        ->and($insight['references'])->toHaveCount(1)
        ->and($insight['references'][0]['amount'])->toBe(150000)
        ->and($insight['references'][0]['category'])->toBe('Makan');

    expect(json_encode($insight))->not->toContain('888888')
        ->and(json_encode($insight))->not->toContain('Belanja Pengguna Lain');
});

it('mengembalikan insight yang sama pada retry idempoten tanpa memanggil provider lagi', function () {
    siSeedUserData($this->user);
    $conversation = siConversationFor($this->user);

    siFakeGemini([
        siFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        siTextResponse('Ringkasan bulan ini sudah siap.'),
    ]);

    $first = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Ringkas keuangan saya.',
        'client_message_id' => 'insight-retry-001',
    ])->assertOk();

    $second = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Ringkas keuangan saya.',
        'client_message_id' => 'insight-retry-001',
    ])->assertOk();

    expect($second->json('data.assistant_message.id'))->toBe($first->json('data.assistant_message.id'))
        ->and($second->json('data.assistant_message.metadata.insight.type'))->toBe('financial_summary')
        ->and($conversation->messages()->count())->toBe(2);

    // Satu putaran tool + satu jawaban final, tidak diulang pada retry.
    Http::assertSentCount(2);
});

it('memisahkan beberapa pemanggilan tool yang sama per periode sebagai combined', function () {
    siSeedUserData($this->user);

    // Tambah data Oktober agar perbandingan dua periode punya angka berbeda.
    $wallet = $this->user->wallets()->firstOrFail();
    $category = $this->user->categories()->where('type', 'expense')->firstOrFail();
    $this->user->transactions()->create([
        'wallet_id' => $wallet->id, 'category_id' => $category->id, 'type' => 'expense',
        'amount' => 400000, 'transaction_date' => '2026-10-10', 'notes' => 'Makan Oktober',
    ]);

    $conversation = siConversationFor($this->user);

    siFakeGemini([
        siFunctionCallResponse([
            [
                'name' => 'get_financial_summary',
                'args' => ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31'],
                'id' => 'call-1',
            ],
            [
                'name' => 'get_financial_summary',
                'args' => ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30'],
                'id' => 'call-2',
            ],
        ]),
        siTextResponse('Pengeluaran Oktober lebih kecil daripada November.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Bandingkan pengeluaran Oktober dan November 2026.',
    ])->assertOk();

    $insight = siInsightFromResponse($response);

    expect($insight['type'])->toBe('combined')
        ->and($insight['source_tools'])->toBe(['get_financial_summary'])
        ->and($insight['record_count'])->toBeNull()
        ->and($insight['sources'])->toHaveCount(2);

    $sources = collect($insight['sources']);
    $october = $sources->firstWhere('period.from', '2026-10-01');
    $november = $sources->firstWhere('period.from', '2026-11-01');

    expect($october['period']['to'])->toBe('2026-10-31')
        ->and(collect($october['metrics'])->firstWhere('key', 'expense')['amount'])->toBe(400000)
        ->and($november['period']['to'])->toBe('2026-11-30')
        ->and(collect($november['metrics'])->firstWhere('key', 'expense')['amount'])->toBe(150000);
});
