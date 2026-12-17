<?php

use App\Exceptions\FinancialToolException;
use App\Exceptions\UnknownFinancialToolException;
use App\Models\AiMessage;
use App\Models\SmartActionDraft;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AiSystemPrompt;
use App\Services\BalanceService;
use App\Support\Ai\SmartActions\SmartActionToolRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    Carbon::setTestNow(Carbon::create(2026, 12, 17, 10, 0, 0, 'Asia/Jakarta'));

    $this->user = User::factory()->create();
    $this->other = User::factory()->create();

    $this->wallet = $this->user->wallets()->create([
        'name' => 'Dompet Utama',
        'type' => 'cash',
        'opening_balance' => 100000,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
        'is_active' => true,
    ]);
    $this->category = $this->user->categories()->create([
        'name' => 'Makan',
        'type' => 'expense',
        'icon_key' => 'food',
    ]);
    $this->incomeCategory = $this->user->categories()->create([
        'name' => 'Gaji',
        'type' => 'income',
        'icon_key' => 'salary',
    ]);

    $this->otherWallet = $this->other->wallets()->create([
        'name' => 'Dompet Lain',
        'type' => 'cash',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
        'is_active' => true,
    ]);
    $this->otherCategory = $this->other->categories()->create([
        'name' => 'Rahasia',
        'type' => 'expense',
        'icon_key' => 'other',
    ]);

    $this->conversation = $this->user->aiConversations()->create(['title' => 'Percakapan baru']);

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

function smartActionFcGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-fc-test:generateContent';
}

/**
 * @return array<string, mixed>
 */
function smartActionFcFunctionCallResponse(array $calls): array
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
function smartActionFcTextResponse(string $text): array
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
 * @param  list<array<string, mixed>>  $responses
 * @return ArrayObject<int, ClientRequest>
 */
function smartActionFcFakeGemini(array $responses): ArrayObject
{
    $url = smartActionFcGeminiUrl();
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
function smartActionFcFunctionResponses(ClientRequest $request): array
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

it('menyiapkan draft transaksi lewat Gemini tanpa membuat transaksi', function () {
    // Pengguna lain memiliki nama kategori dan dompet yang sama. Resolusi
    // harus tetap memakai data milik pengguna percakapan.
    $this->other->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);
    $this->other->wallets()->create([
        'name' => 'Dompet Utama',
        'type' => 'cash',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
        'is_active' => true,
    ]);

    $requests = smartActionFcFakeGemini([
        smartActionFcFunctionCallResponse([
            [
                'name' => 'create_transaction_draft',
                'args' => [
                    'type' => 'expense',
                    'amount' => 25000,
                    'transaction_date' => '2026-12-17',
                    'category' => 'Makan',
                    'wallet' => 'Dompet Utama',
                    'notes' => 'Makan siang',
                ],
                'id' => 'call-draft-1',
            ],
        ]),
        smartActionFcTextResponse('Draft pengeluaran Rp25.000 sudah disiapkan. Silakan periksa dan konfirmasi di aplikasi.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
        'content' => 'Tolong catat pengeluaran 25 ribu untuk makan siang hari ini.',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Draft pengeluaran Rp25.000 sudah disiapkan. Silakan periksa dan konfirmasi di aplikasi.')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.status', 'pending')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.action_type', 'create_transaction')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.type', 'expense')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.amount', 25000)
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.transaction_date', '2026-12-17')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.category', 'Makan')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.wallet', 'Dompet Utama')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.notes', 'Makan siang')
        ->assertJsonMissingPath('data.assistant_message.metadata.smart_actions.0.user_id');

    $draft = SmartActionDraft::query()->sole();

    expect($draft->user_id)->toBe($this->user->id)
        ->and($draft->conversation_id)->toBe($this->conversation->id)
        ->and($draft->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->payload['category_id'])->toBe($this->category->id)
        ->and($draft->payload['wallet_id'])->toBe($this->wallet->id)
        ->and($draft->payload['amount'])->toBe(25000)
        ->and(Transaction::query()->count())->toBe(0)
        ->and(app(BalanceService::class)->forWallet($this->wallet))->toBe(100000)
        ->and($response->json('data.assistant_message.metadata.smart_actions.0.id'))->toBe($draft->public_id);

    // Request pertama menawarkan tool draft bersama delapan financial tools.
    $declarations = array_column($requests[0]->data()['tools'][0]['functionDeclarations'], 'name');
    expect($declarations)->toContain('create_transaction_draft')
        ->and($declarations)->toContain('create_budget_draft')
        ->and($declarations)->toContain('update_budget_draft')
        ->and($declarations)->toContain('create_wallet_goal_draft')
        ->and($declarations)->toContain('update_wallet_goal_draft')
        ->and($declarations)->toHaveCount(13);

    // Hasil tool ke Gemini berupa ringkasan aman tanpa ID internal database.
    $functionResponses = smartActionFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['name'])->toBe('create_transaction_draft')
        ->and($functionResponses[0]['id'])->toBe('call-draft-1')
        ->and($functionResponses[0]['response']['result']['requires_user_confirmation'])->toBeTrue()
        ->and($functionResponses[0]['response']['result']['draft']['id'])->toBe($draft->public_id)
        ->and($functionResponses[0]['response']['result']['draft']['payload'])->toBe([
            'type' => 'expense',
            'amount' => 25000,
            'transaction_date' => '2026-12-17',
            'category' => 'Makan',
            'wallet' => 'Dompet Utama',
            'notes' => 'Makan siang',
        ]);

    expect(str_contains($requests[0]->body(), 'test-gemini-key'))->toBeFalse();
});

it('menolak kategori dan dompet milik pengguna lain melalui tool draft', function () {
    $requests = smartActionFcFakeGemini([
        smartActionFcFunctionCallResponse([
            [
                'name' => 'create_transaction_draft',
                'args' => [
                    'type' => 'expense',
                    'amount' => 25000,
                    'transaction_date' => '2026-12-17',
                    'category' => 'Rahasia',
                    'wallet' => 'Dompet Utama',
                ],
                'id' => 'call-category',
            ],
            [
                'name' => 'create_transaction_draft',
                'args' => [
                    'type' => 'expense',
                    'amount' => 25000,
                    'transaction_date' => '2026-12-17',
                    'category' => 'Makan',
                    'wallet' => 'Dompet Lain',
                ],
                'id' => 'call-wallet',
            ],
        ]),
        smartActionFcTextResponse('Kategori atau dompet itu tidak tersedia. Boleh pilih yang lain?'),
    ]);

    $this->actingAs($this->user)->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
        'content' => 'Catat pengeluaran 25 ribu pakai kategori Rahasia di Dompet Lain.',
    ])->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Kategori atau dompet itu tidak tersedia. Boleh pilih yang lain?');

    $functionResponses = smartActionFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(2)
        ->and($functionResponses[0]['response']['error']['fields'])->toHaveKey('category')
        ->and($functionResponses[1]['response']['error']['fields'])->toHaveKey('wallet')
        ->and($functionResponses[0]['response']['error']['fields']['category'][0])->toContain('Makan')
        ->and(SmartActionDraft::query()->count())->toBe(0)
        ->and(Transaction::query()->count())->toBe(0);
});

it('menolak parameter draft tidak valid dan user_id tanpa membuat draft', function () {
    $registry = app(SmartActionToolRegistry::class);

    $valid = [
        'type' => 'expense',
        'amount' => 25000,
        'transaction_date' => '2026-12-17',
        'category' => 'Makan',
        'wallet' => 'Dompet Utama',
    ];

    $invalidInputs = [
        array_merge($valid, ['amount' => 0]),
        array_merge($valid, ['amount' => 25000.5]),
        array_merge($valid, ['amount' => '25000']),
        array_merge($valid, ['type' => 'transfer']),
        array_merge($valid, ['transaction_date' => '2026-12-19']),
        array_merge($valid, ['category' => 'Gaji']),
        array_merge($valid, ['category' => 'Tidak Ada']),
        array_merge($valid, ['wallet' => 'Tidak Ada']),
        array_merge($valid, ['user_id' => $this->other->id]),
        array_diff_key($valid, ['category' => true]),
        array_diff_key($valid, ['wallet' => true]),
    ];

    foreach ($invalidInputs as $input) {
        expect(fn () => $registry->execute(
            $this->user,
            $this->conversation,
            'create_transaction_draft',
            $input,
        ))->toThrow(FinancialToolException::class);
    }

    expect(fn () => $registry->execute(
        $this->user,
        $this->conversation,
        'unknown_action_tool',
        $valid,
    ))->toThrow(UnknownFinancialToolException::class);

    expect($registry->names())->toBe([
        'create_transaction_draft',
        'create_budget_draft',
        'update_budget_draft',
        'create_wallet_goal_draft',
        'update_wallet_goal_draft',
    ])
        ->and(SmartActionDraft::query()->count())->toBe(0)
        ->and(Transaction::query()->count())->toBe(0);
});

it('tidak membuat draft kedua saat chat dengan client_message_id yang sama diulang', function () {
    $requests = smartActionFcFakeGemini([
        smartActionFcFunctionCallResponse([
            [
                'name' => 'create_transaction_draft',
                'args' => [
                    'type' => 'expense',
                    'amount' => 25000,
                    'transaction_date' => '2026-12-17',
                    'category' => 'Makan',
                    'wallet' => 'Dompet Utama',
                ],
                'id' => 'call-draft-idem',
            ],
        ]),
        smartActionFcTextResponse('Draft sudah disiapkan.'),
    ]);

    $payload = [
        'content' => 'Catat pengeluaran 25 ribu untuk makan.',
        'client_message_id' => 'draft_msg_idem_1',
    ];

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", $payload)
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", $payload)
        ->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Draft sudah disiapkan.');

    expect($requests)->toHaveCount(2)
        ->and(SmartActionDraft::query()->count())->toBe(1)
        ->and(Transaction::query()->count())->toBe(0)
        ->and($this->conversation->messages()->where('role', AiMessage::ROLE_USER)->count())->toBe(1)
        ->and($this->conversation->messages()->where('role', AiMessage::ROLE_ASSISTANT)->count())->toBe(1);
});

it('menggabungkan financial tool dan draft tool tanpa merusak structured insight', function () {
    $this->user->transactions()->create([
        'wallet_id' => $this->wallet->id,
        'category_id' => $this->category->id,
        'type' => 'expense',
        'amount' => 15000,
        'transaction_date' => '2026-12-16',
        'notes' => 'Sebelumnya',
    ]);

    $requests = smartActionFcFakeGemini([
        smartActionFcFunctionCallResponse([
            [
                'name' => 'get_financial_summary',
                'args' => ['period' => 'current_month'],
                'id' => 'call-summary',
            ],
            [
                'name' => 'create_transaction_draft',
                'args' => [
                    'type' => 'expense',
                    'amount' => 25000,
                    'transaction_date' => '2026-12-17',
                    'category' => 'Makan',
                    'wallet' => 'Dompet Utama',
                ],
                'id' => 'call-draft-combined',
            ],
        ]),
        smartActionFcTextResponse('Pengeluaranmu bulan ini Rp15.000. Draft Rp25.000 sudah disiapkan.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
        'content' => 'Berapa pengeluaran bulan ini, lalu catat makan siang 25 ribu.',
    ])->assertOk();

    $response->assertJsonPath('data.assistant_message.metadata.insight.type', 'financial_summary')
        ->assertJsonPath('data.assistant_message.metadata.insight.metrics.1.key', 'expense')
        ->assertJsonPath('data.assistant_message.metadata.insight.metrics.1.amount', 15000)
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.status', 'pending')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.amount', 25000);

    expect(smartActionFcFunctionResponses($requests[1]))->toHaveCount(2)
        ->and(SmartActionDraft::query()->count())->toBe(1)
        ->and(Transaction::query()->count())->toBe(1);
});

it('system prompt menjelaskan tool draft dan tanggal hari ini', function () {
    $prompt = app(AiSystemPrompt::class)->text();

    expect($prompt)->toContain('create_transaction_draft')
        ->and($prompt)->toContain('2026-12-17')
        ->and($prompt)->toContain('Jangan menebak kategori atau dompet')
        ->and($prompt)->toContain('Kamu hanya membaca data')
        ->and($prompt)->toContain('delapan tool');
});
