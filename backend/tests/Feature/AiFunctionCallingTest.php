<?php

use App\Contracts\AiProvider;
use App\Contracts\AiToolCallingProvider;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\AiDiagnostics;
use App\Services\AiSystemPrompt;
use App\Services\OpenAiProvider;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    Carbon::setTestNow(Carbon::create(2026, 11, 20, 10, 0, 0, 'Asia/Jakarta'));

    $this->user = User::factory()->create();
    $this->other = User::factory()->create();

    config([
        'ai.provider' => 'gemini',
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-fc-test',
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

function aiFcGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-fc-test:generateContent';
}

function aiFcConversationFor(User $user): AiConversation
{
    return $user->aiConversations()->create(['title' => 'Percakapan baru']);
}

/**
 * Data pengguna biasa: pemasukan 5.000.000 dan pengeluaran 150.000 di November 2026.
 */
function aiFcSeedUserData(User $user): void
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
 * Data pengguna lain dengan penanda nominal unik 888.888.
 */
function aiFcSeedOtherUserData(User $user): void
{
    $wallet = $user->wallets()->create([
        'name' => 'Dompet Lain', 'type' => 'cash', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $category = $user->categories()->create(['name' => 'Lain', 'type' => 'expense', 'icon_key' => 'other']);

    $user->transactions()->create([
        'wallet_id' => $wallet->id, 'category_id' => $category->id, 'type' => 'expense',
        'amount' => 888888, 'transaction_date' => '2026-11-05', 'notes' => 'Belanja Pengguna Lain',
    ]);
}

/**
 * @return array<string, mixed>
 */
function aiFcFunctionCallResponse(array $calls): array
{
    return [
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => array_map(fn (array $call) => ['functionCall' => $call], $calls),
            ],
        ]],
        'usageMetadata' => [
            'promptTokenCount' => 10,
            'candidatesTokenCount' => 5,
            'totalTokenCount' => 15,
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function aiFcTextResponse(string $text): array
{
    return [
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => [['text' => $text]],
            ],
        ]],
        'usageMetadata' => [
            'promptTokenCount' => 10,
            'candidatesTokenCount' => 5,
            'totalTokenCount' => 15,
        ],
    ];
}

/**
 * Fake Gemini yang menyimpan setiap request berurutan.
 *
 * @param  list<array<string, mixed>>  $responses
 * @return ArrayObject<int, ClientRequest>
 */
function aiFcFakeGemini(array $responses): ArrayObject
{
    $url = aiFcGeminiUrl();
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
function aiFcFunctionResponses(ClientRequest $request): array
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

it('menjalankan financial tool lewat registry dan menyimpan satu jawaban akhir', function () {
    aiFcSeedUserData($this->user);
    aiFcSeedOtherUserData($this->other);
    $conversation = aiFcConversationFor($this->user);

    $requests = aiFcFakeGemini([
        aiFcFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        aiFcTextResponse('Pengeluaranmu bulan ini Rp150.000 dari 2 transaksi.'),
    ]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya bulan ini?',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Pengeluaranmu bulan ini Rp150.000 dari 2 transaksi.')
        ->assertJsonPath('data.assistant_message.metadata.provider', 'gemini')
        ->assertJsonPath('data.assistant_message.metadata.model', 'gemini-fc-test')
        ->assertJsonPath('data.assistant_message.metadata.usage.total_tokens', 30)
        ->assertJsonPath('data.conversation.message_count', 2);

    $conversation->refresh();
    expect($conversation->messages()->count())->toBe(2)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_USER)->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(1);

    // Request pertama memuat deklarasi financial tools dari FinancialToolRegistry
    // diikuti tool draft Smart Action.
    $firstPayload = $requests[0]->data();
    expect(array_column($firstPayload['tools'][0]['functionDeclarations'], 'name'))->toBe([
        'get_financial_summary',
        'get_category_breakdown',
        'get_wallet_activity',
        'get_largest_expense',
        'get_recent_transactions',
        'get_spending_trends',
        'get_financial_insights',
        'simulate_purchase_impact',
        'create_transaction_draft',
        'create_budget_draft',
        'update_budget_draft',
        'create_wallet_goal_draft',
        'update_wallet_goal_draft',
    ]);
    expect(str_contains($requests[0]->body(), 'test-gemini-key'))->toBeFalse();

    // Hasil tool yang dikirim balik berisi data aktual pengguna, bukan pengguna lain.
    $functionResponses = aiFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['name'])->toBe('get_financial_summary')
        ->and($functionResponses[0]['id'])->toBe('call-1')
        ->and($functionResponses[0]['response']['result']['expense'])->toBe(150000)
        ->and($functionResponses[0]['response']['result']['income'])->toBe(5000000)
        ->and($functionResponses[0]['response']['result']['transaction_count'])->toBe(2)
        ->and($functionResponses[0]['response']['result']['period']['from'])->toBe('2026-11-01');

    foreach ($requests as $request) {
        expect(str_contains($request->body(), '888888'))->toBeFalse();
    }
});

it('menjawab pesan pertama pada percakapan baru walau tool dipanggil tanpa argumen', function () {
    $requests = aiFcFakeGemini([
        aiFcFunctionCallResponse([
            ['name' => 'get_spending_trends', 'args' => []],
        ]),
        aiFcTextResponse('Bulan dengan pengeluaran tertinggi belum bisa ditentukan karena datanya masih kosong.'),
    ]);

    $created = $this->actingAs($this->user)
        ->postJson('/api/ai/conversations')
        ->assertCreated()
        ->json('data');

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$created['id']}/chat", [
        'content' => 'Dibulan apa, pengeluaran ku paling tinggi?',
        'client_message_id' => 'msg_new_conversation_first_turn',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.conversation.id', $created['id'])
        ->assertJsonPath('data.conversation.message_count', 2)
        ->assertJsonPath('data.assistant_message.role', AiMessage::ROLE_ASSISTANT)
        ->assertJsonPath('data.assistant_message.content', 'Bulan dengan pengeluaran tertinggi belum bisa ditentukan karena datanya masih kosong.');

    $conversation = AiConversation::query()->findOrFail($created['id']);
    expect($conversation->messages()->count())->toBe(2)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_USER)->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_USER)->value('content'))
        ->toBe('Dibulan apa, pengeluaran ku paling tinggi?');

    // Regresi: args kosong dari Gemini harus diputar ulang sebagai {} agar
    // request round 2 tidak ditolak Gemini dengan 400 INVALID_ARGUMENT.
    $secondBody = json_decode($requests[1]->body(), false, 512, JSON_THROW_ON_ERROR);
    $echoedArgs = $secondBody->contents[1]->parts[0]->functionCall->args;

    expect($echoedArgs)->toBeInstanceOf(stdClass::class)
        ->and(json_encode($echoedArgs))->toBe('{}');
});

it('menjaga konteks tiga percakapan baru tetap terpisah saat dibuat berurutan', function () {
    $requests = aiFcFakeGemini([
        aiFcTextResponse('Jawaban untuk percakapan A.'),
        aiFcTextResponse('Jawaban untuk percakapan B.'),
        aiFcTextResponse('Jawaban untuk percakapan C.'),
        aiFcTextResponse('Jawaban lanjutan percakapan A.'),
    ]);

    $this->actingAs($this->user);

    $ids = [];
    foreach (['A', 'B', 'C'] as $label) {
        $ids[$label] = $this->postJson('/api/ai/conversations')
            ->assertCreated()
            ->json('data.id');
    }

    foreach (['A' => 'Pertanyaan pertama A', 'B' => 'Pertanyaan pertama B', 'C' => 'Pertanyaan pertama C'] as $label => $content) {
        $this->postJson("/api/ai/conversations/{$ids[$label]}/chat", [
            'content' => $content,
            'client_message_id' => 'msg-'.strtolower($label).'-1',
        ])
            ->assertOk()
            ->assertJsonPath('data.assistant_message.content', 'Jawaban untuk percakapan '.$label.'.')
            ->assertJsonPath('data.conversation.message_count', 2);
    }

    $this->postJson("/api/ai/conversations/{$ids['A']}/chat", [
        'content' => 'Pertanyaan kedua A',
        'client_message_id' => 'msg-a-2',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Jawaban lanjutan percakapan A.')
        ->assertJsonPath('data.conversation.message_count', 4);

    // Setiap request hanya membawa konteks percakapan aktif.
    expect($requests[0]->data()['contents'])->toBe([
        ['role' => 'user', 'parts' => [['text' => 'Pertanyaan pertama A']]],
    ])->and($requests[1]->data()['contents'])->toBe([
        ['role' => 'user', 'parts' => [['text' => 'Pertanyaan pertama B']]],
    ])->and($requests[2]->data()['contents'])->toBe([
        ['role' => 'user', 'parts' => [['text' => 'Pertanyaan pertama C']]],
    ])->and($requests[3]->data()['contents'])->toBe([
        ['role' => 'user', 'parts' => [['text' => 'Pertanyaan pertama A']]],
        ['role' => 'model', 'parts' => [['text' => 'Jawaban untuk percakapan A.']]],
        ['role' => 'user', 'parts' => [['text' => 'Pertanyaan kedua A']]],
    ]);

    $ownLabels = ['A', 'B', 'C', 'A'];
    $violations = [];
    foreach ($requests as $index => $request) {
        $body = $request->body();
        foreach (['A', 'B', 'C'] as $label) {
            if ($label === $ownLabels[$index]) {
                continue;
            }
            foreach (['Pertanyaan pertama '.$label, 'Jawaban untuk percakapan '.$label.'.'] as $foreign) {
                if (str_contains($body, $foreign)) {
                    $violations[] = $index.':'.$foreign;
                }
            }
        }
    }
    expect($violations)->toBe([]);

    // Reload/detail tetap memuat pesan yang tersimpan untuk percakapan yang dipilih.
    $detailA = $this->getJson("/api/ai/conversations/{$ids['A']}")
        ->assertOk()
        ->json('data.messages');
    $detailB = $this->getJson("/api/ai/conversations/{$ids['B']}")
        ->assertOk()
        ->json('data.messages');

    expect(array_column($detailA, 'content'))->toBe([
        'Pertanyaan pertama A',
        'Jawaban untuk percakapan A.',
        'Pertanyaan kedua A',
        'Jawaban lanjutan percakapan A.',
    ])->and(array_column($detailB, 'content'))->toBe([
        'Pertanyaan pertama B',
        'Jawaban untuk percakapan B.',
    ]);
});

it('menolak tool yang tidak terdaftar tanpa mengubah data pengguna', function () {
    aiFcSeedUserData($this->user);
    $conversation = aiFcConversationFor($this->user);

    $requests = aiFcFakeGemini([
        aiFcFunctionCallResponse([['name' => 'delete_all_transactions', 'args' => ['period' => 'current_month']]]),
        aiFcTextResponse('Maaf, tool tersebut tidak tersedia di MyDuid.'),
    ]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Hapus semua transaksi saya.',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Maaf, tool tersebut tidak tersedia di MyDuid.');

    $functionResponses = aiFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['name'])->toBe('delete_all_transactions')
        ->and($functionResponses[0]['response']['error']['message'])->toBe('Tool keuangan tidak dikenal.');

    expect($this->user->transactions()->count())->toBe(2);
});

it('menolak user_id dari Gemini dan tetap memakai pengguna percakapan', function () {
    aiFcSeedUserData($this->user);
    aiFcSeedOtherUserData($this->other);
    $conversation = aiFcConversationFor($this->user);

    $requests = aiFcFakeGemini([
        aiFcFunctionCallResponse([[
            'name' => 'get_financial_summary',
            'args' => ['period' => 'current_month', 'user_id' => $this->other->id],
        ]]),
        aiFcFunctionCallResponse([['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']]]),
        aiFcTextResponse('Pengeluaranmu bulan ini Rp150.000.'),
    ]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya?',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Pengeluaranmu bulan ini Rp150.000.');

    $secondResponses = aiFcFunctionResponses($requests[1]);
    expect($secondResponses)->toHaveCount(1)
        ->and($secondResponses[0]['response']['error']['message'])->toBe('Parameter tool keuangan tidak dikenal.')
        ->and($secondResponses[0]['response']['error']['fields']['input'][0])->toContain('user_id');

    // Request ketiga memuat kumulatif: error putaran pertama lalu hasil putaran kedua.
    $thirdResponses = aiFcFunctionResponses($requests[2]);
    expect($thirdResponses)->toHaveCount(2)
        ->and($thirdResponses[1]['response']['result']['expense'])->toBe(150000);

    foreach ($requests as $request) {
        expect(str_contains($request->body(), '888888'))->toBeFalse();
    }

    // Jawaban tersimpan adalah teks final model, bukan angka karangan backend.
    expect($conversation->refresh()->messages()->where('role', AiMessage::ROLE_ASSISTANT)->first()->content)
        ->toBe('Pengeluaranmu bulan ini Rp150.000.');
});

it('menghormati batas tiga putaran tool calling dalam satu giliran', function () {
    aiFcSeedUserData($this->user);
    $conversation = aiFcConversationFor($this->user);

    $call = [['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']]];
    $requests = aiFcFakeGemini([
        aiFcFunctionCallResponse($call),
        aiFcFunctionCallResponse($call),
        aiFcFunctionCallResponse($call),
        aiFcTextResponse('Berikut ringkasan dari data yang sudah ada.'),
    ]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Bandingkan keuangan saya.',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Berikut ringkasan dari data yang sudah ada.');

    expect($requests)->toHaveCount(4);

    // Final synthesis starts immediately after the third executed tool round.
    $finalPayload = $requests[3]->data();
    expect(array_key_exists('tools', $finalPayload))->toBeFalse();
    $lastContent = $finalPayload['contents'][array_key_last($finalPayload['contents'])];
    expect($lastContent['parts'][0]['text'])->toContain('Batas pemanggilan tool');

    // All three executed tool responses remain in the final synthesis request.
    $functionResponses = aiFcFunctionResponses($requests[3]);
    $success = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['result'])));
    $errors = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['error'])));

    expect($success)->toHaveCount(3)
        ->and($errors)->toHaveCount(0);

    expect($conversation->refresh()->messages()->count())->toBe(2);
});

it('menghormati batas lima pemanggilan tool dalam satu giliran', function () {
    aiFcSeedUserData($this->user);
    $conversation = aiFcConversationFor($this->user);

    $calls = [
        ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
        ['name' => 'get_category_breakdown', 'args' => ['period' => 'current_month']],
        ['name' => 'get_largest_expense', 'args' => ['period' => 'current_month']],
    ];
    $requests = aiFcFakeGemini([
        aiFcFunctionCallResponse($calls),
        aiFcFunctionCallResponse($calls),
        aiFcTextResponse('Cukup segini dulu ya.'),
    ]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Rincikan keuangan saya.',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Cukup segini dulu ya.');

    expect($requests)->toHaveCount(3)
        ->and(array_key_exists('tools', $requests[2]->data()))->toBeFalse();

    // Total eksekusi terbatas lima: tiga di putaran pertama dan dua di putaran kedua.
    $functionResponses = aiFcFunctionResponses($requests[2]);
    $success = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['result'])));
    $errors = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['error'])));

    expect($success)->toHaveCount(5)
        ->and($errors)->toHaveCount(1)
        ->and($errors[0]['response']['error']['message'])->toContain('Batas pemanggilan tool');

    expect($conversation->refresh()->messages()->count())->toBe(2);
});

it('tidak mengulang tool calling saat request dengan client_message_id yang sama diulang', function () {
    aiFcSeedUserData($this->user);
    $conversation = aiFcConversationFor($this->user);

    $captured = new ArrayObject;
    Http::fake(function (ClientRequest $request) use ($captured) {
        $index = $captured->count();
        $captured->append($request);

        return match ($index) {
            0 => Http::response(['error' => ['message' => 'temporary failure']], 500),
            1 => Http::response(aiFcFunctionCallResponse([
                ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
            ])),
            default => Http::response(aiFcTextResponse('Akhirnya berhasil.')),
        };
    });

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya?',
        'client_message_id' => 'fc-retry-001',
    ])->assertStatus(502);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya?',
        'client_message_id' => 'fc-retry-001',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Akhirnya berhasil.');

    $conversation->refresh();
    expect($conversation->messages()->count())->toBe(2)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_USER)->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(1)
        ->and($captured)->toHaveCount(3);
});

it('tetap menjawab chat teks biasa tanpa function call dari model', function () {
    $conversation = aiFcConversationFor($this->user);
    $requests = aiFcFakeGemini([aiFcTextResponse('Halo! Aku siap membantu soal keuanganmu.')]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Halo i-AI',
    ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Halo! Aku siap membantu soal keuanganmu.')
        ->assertJsonPath('data.assistant_message.metadata.provider', 'gemini');

    expect($requests)->toHaveCount(1)
        ->and(isset($requests[0]->data()['tools']))->toBeTrue()
        ->and($conversation->refresh()->messages()->count())->toBe(2);
});

it('uses a fresh deadline per simulated request and one correlation ID per chat turn', function () {
    $firstConversation = aiFcConversationFor($this->user);
    $secondConversation = aiFcConversationFor($this->user);
    $firstCorrelationId = 'chat-turn-first-001';
    $secondCorrelationId = 'chat-turn-second-002';
    $requestCorrelationIds = [];
    $captured = new ArrayObject;
    $responses = [
        aiFcFunctionCallResponse([['name' => 'unknown_read_tool', 'args' => []]]),
        aiFcTextResponse('Tool itu tidak tersedia.'),
        aiFcTextResponse('Permintaan kedua berhasil.'),
    ];
    $originalRequestStartTime = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
    $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true) - 3600;

    Http::fake(function (ClientRequest $request) use (&$requestCorrelationIds, $captured, $responses) {
        $requestCorrelationIds[] = app(AiDiagnostics::class)->correlationId();
        $captured->append($request);

        return Http::response($responses[$captured->count() - 1]);
    });

    Log::spy();

    try {
        $firstResponse = $this->actingAs($this->user)
            ->withHeader('X-Request-Id', $firstCorrelationId)
            ->postJson("/api/ai/conversations/{$firstConversation->id}/chat", [
                'content' => 'Tolong lihat data saya.',
            ])
            ->assertOk()
            ->assertHeader('X-Correlation-ID', $firstCorrelationId);

        $secondResponse = $this->actingAs($this->user)
            ->withHeader('X-Request-Id', $secondCorrelationId)
            ->postJson("/api/ai/conversations/{$secondConversation->id}/chat", [
                'content' => 'Halo i-AI',
            ])
            ->assertOk()
            ->assertHeader('X-Correlation-ID', $secondCorrelationId);
    } finally {
        if ($originalRequestStartTime === null) {
            unset($_SERVER['REQUEST_TIME_FLOAT']);
        } else {
            $_SERVER['REQUEST_TIME_FLOAT'] = $originalRequestStartTime;
        }
    }

    expect($firstResponse->json('data.assistant_message.content'))->toBe('Tool itu tidak tersedia.')
        ->and($secondResponse->json('data.assistant_message.content'))->toBe('Permintaan kedua berhasil.')
        ->and($requestCorrelationIds)->toBe([
            $firstCorrelationId,
            $firstCorrelationId,
            $secondCorrelationId,
        ]);

    Log::shouldHaveReceived('info')
        ->with('AI chat provider request completed.', Mockery::on(function (array $context) use ($firstCorrelationId, $secondCorrelationId) {
            return in_array($context['correlation_id'] ?? null, [$firstCorrelationId, $secondCorrelationId], true)
                && isset($context['round'], $context['duration_ms'], $context['http_status']);
        }))
        ->times(3);
});

it('system prompt menjelaskan delapan financial tools sebagai satu-satunya sumber data', function () {
    $prompt = app(AiSystemPrompt::class)->text();

    expect($prompt)->toContain('get_financial_summary')
        ->and($prompt)->toContain('get_category_breakdown')
        ->and($prompt)->toContain('get_wallet_activity')
        ->and($prompt)->toContain('get_largest_expense')
        ->and($prompt)->toContain('get_recent_transactions')
        ->and($prompt)->toContain('get_spending_trends')
        ->and($prompt)->toContain('get_financial_insights')
        ->and($prompt)->toContain('simulate_purchase_impact')
        ->and($prompt)->toContain('sumber data keuangan pribadi')
        ->and($prompt)->toContain('Sertakan periode data')
        ->and($prompt)->toContain('parsial')
        ->and($prompt)->toContain('Jangan menghitung ulang')
        ->and($prompt)->toContain('PIN, OTP')
        ->and($prompt)->toContain('Kamu hanya membaca data')
        ->and($prompt)->not->toContain('BELUM memiliki akses ke data transaksi');
});

it('mempertahankan OpenAIProvider sebagai provider chat teks tanpa function calling', function () {
    $provider = new OpenAiProvider(
        configuredProvider: 'openai',
        apiKey: 'test-key',
        model: 'gpt-test',
        baseUrl: 'https://api.openai.com/v1',
        timeout: 10,
        connectTimeout: 5,
        maxOutputTokens: 100,
        diagnostics: new AiDiagnostics,
    );

    expect($provider)->toBeInstanceOf(AiProvider::class)
        ->and($provider)->not->toBeInstanceOf(AiToolCallingProvider::class);
});

it('mengembalikan 504 terkendali saat budget chat habis dan user message tetap tersimpan', function () {
    $conversation = aiFcConversationFor($this->user);
    config(['ai.chat_timeout' => 1]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya?',
        'client_message_id' => 'budget-exhausted-001',
    ])
        ->assertStatus(504)
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
        ->assertHeader('X-Correlation-ID')
        ->assertJsonPath('message', 'Layanan i-AI tidak merespons tepat waktu. Silakan coba lagi.')
        ->assertJsonPath('data.user_message.content', 'Berapa pengeluaran saya?');

    // Request ulang dengan idempotency key yang sama tidak menggandakan pesan.
    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Berapa pengeluaran saya?',
        'client_message_id' => 'budget-exhausted-001',
    ])->assertStatus(504);

    $conversation->refresh();
    expect($conversation->messages()->where('role', AiMessage::ROLE_USER)->count())->toBe(1)
        ->and($conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(0);

    // Anggaran habis berarti provider tidak boleh dipanggil sama sekali.
    Http::assertNothingSent();
});
