<?php

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Budget;
use App\Models\SmartActionDraft;
use App\Models\User;
use App\Services\AiSystemPrompt;
use App\Services\BudgetService;
use App\Services\SmartActionDraftService;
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
        'opening_balance' => 1000000,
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
    $this->conversation = $this->user->aiConversations()->create(['title' => 'Percakapan baru']);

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
    $this->otherConversation = $this->other->aiConversations()->create(['title' => 'Percakapan lain']);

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

function createBudgetDraftSeed(User $user, AiConversation $conversation, array $overrides = []): SmartActionDraft
{
    return app(SmartActionDraftService::class)->createBudgetDraft($user, $conversation, array_merge([
        'category' => 'Makan',
        'wallet' => 'Dompet Utama',
        'year' => 2026,
        'month' => 12,
        'limit_amount' => 500000,
    ], $overrides));
}

function updateBudgetDraftSeed(User $user, AiConversation $conversation, Budget $budget, int $limitAmount = 750000): SmartActionDraft
{
    return app(SmartActionDraftService::class)->createUpdateBudgetDraft($user, $conversation, [
        'budget_id' => $budget->id,
        'limit_amount' => $limitAmount,
    ]);
}

function budgetFcGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-fc-test:generateContent';
}

function budgetFcFunctionCallResponse(array $calls): array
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

function budgetFcTextResponse(string $text): array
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

function budgetFcFakeGemini(array $responses): ArrayObject
{
    $url = budgetFcGeminiUrl();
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

it('membuat draft pembuatan anggaran pending tanpa mengubah tabel budgets', function () {
    $draft = createBudgetDraftSeed($this->user, $this->conversation);

    expect($draft->public_id)->not->toBe('')
        ->and($draft->user_id)->toBe($this->user->id)
        ->and($draft->conversation_id)->toBe($this->conversation->id)
        ->and($draft->action_type)->toBe(SmartActionDraft::ACTION_CREATE_BUDGET)
        ->and($draft->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->payload)->toBe([
            'category_id' => $this->category->id,
            'wallet_id' => $this->wallet->id,
            'year' => 2026,
            'month' => 12,
            'limit_amount' => 500000,
        ])
        ->and($draft->budget_id)->toBeNull()
        ->and(Budget::query()->count())->toBe(0);

    $this->actingAs($this->user)
        ->getJson("/api/ai/smart-actions/{$draft->public_id}")
        ->assertOk()
        ->assertJsonPath('data.action_type', 'create_budget')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.payload.category_id', $this->category->id)
        ->assertJsonPath('data.payload.wallet_id', $this->wallet->id)
        ->assertJsonPath('data.payload.year', 2026)
        ->assertJsonPath('data.payload.month', 12)
        ->assertJsonPath('data.payload.limit_amount', 500000)
        ->assertJsonPath('data.category.name', 'Makan')
        ->assertJsonPath('data.wallet.name', 'Dompet Utama');
});

it('membuat draft perubahan anggaran pending tanpa mengubah batas anggaran existing', function () {
    $budget = $this->user->budgets()->create([
        'category_id' => $this->category->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 12,
        'limit_amount' => 500000,
    ]);

    $draft = updateBudgetDraftSeed($this->user, $this->conversation, $budget, 750000);

    expect($draft->action_type)->toBe(SmartActionDraft::ACTION_UPDATE_BUDGET)
        ->and($draft->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->budget_id)->toBe($budget->id)
        ->and($draft->payload)->toBe([
            'budget_id' => $budget->id,
            'limit_amount' => 750000,
        ])
        ->and($budget->refresh()->limit_amount)->toBe(500000);

    $this->actingAs($this->user)
        ->getJson("/api/ai/smart-actions/{$draft->public_id}")
        ->assertOk()
        ->assertJsonPath('data.action_type', 'update_budget')
        ->assertJsonPath('data.payload.budget_id', $budget->id)
        ->assertJsonPath('data.payload.limit_amount', 750000)
        ->assertJsonPath('data.budget.id', $budget->id)
        ->assertJsonPath('data.budget.limit_amount', 500000);
});

it('memperbarui draft anggaran pending dan memvalidasi ulang seluruh aturan', function () {
    $draft = createBudgetDraftSeed($this->user, $this->conversation);

    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$draft->public_id}", [
            'wallet_id' => null,
            'limit_amount' => 800000,
        ])
        ->assertOk()
        ->assertJsonPath('data.payload.category_id', $this->category->id)
        ->assertJsonPath('data.payload.wallet_id', null)
        ->assertJsonPath('data.payload.limit_amount', 800000);

    $invalidPayloads = [
        [['limit_amount' => 0], 'limit_amount'],
        [['limit_amount' => 50000.5], 'limit_amount'],
        [['limit_amount' => 9000000000001], 'limit_amount'],
        [['year' => 1999], 'year'],
        [['month' => 13], 'month'],
        [['category_id' => null, 'wallet_id' => null], 'category_id'],
        [['category_id' => $this->incomeCategory->id], 'category_id'],
        [['category_id' => $this->otherCategory->id], 'category_id'],
        [['wallet_id' => $this->otherWallet->id], 'wallet_id'],
    ];

    foreach ($invalidPayloads as [$payload, $field]) {
        $this->actingAs($this->user)
            ->patchJson("/api/ai/smart-actions/{$draft->public_id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    expect(Budget::query()->count())->toBe(0);
});

it('mengonfirmasi draft pembuatan anggaran menjadi satu anggaran kanonik', function () {
    $draft = createBudgetDraftSeed($this->user, $this->conversation);

    $response = $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.draft.id', $draft->public_id)
        ->assertJsonPath('data.draft.status', 'confirmed')
        ->assertJsonPath('data.budget.category_id', $this->category->id)
        ->assertJsonPath('data.budget.wallet_id', $this->wallet->id)
        ->assertJsonPath('data.budget.year', 2026)
        ->assertJsonPath('data.budget.month', 12)
        ->assertJsonPath('data.budget.limit_amount', 500000)
        ->assertJsonPath('data.budget.spent', 0)
        ->assertJsonPath('data.budget.remaining', 500000)
        ->assertJsonPath('data.budget.status', 'healthy');

    $budget = Budget::query()->sole();

    expect($budget->user_id)->toBe($this->user->id)
        ->and($response->json('data.draft.budget_id'))->toBe($budget->id)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_CONFIRMED)
        ->and($draft->budget_id)->toBe($budget->id);
});

it('mengonfirmasi draft perubahan anggaran dan hanya mengubah limit_amount', function () {
    $budget = $this->user->budgets()->create([
        'category_id' => $this->category->id,
        'wallet_id' => $this->wallet->id,
        'year' => 2026,
        'month' => 12,
        'limit_amount' => 500000,
    ]);

    $draft = updateBudgetDraftSeed($this->user, $this->conversation, $budget, 900000);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.draft.status', 'confirmed')
        ->assertJsonPath('data.draft.budget_id', $budget->id)
        ->assertJsonPath('data.budget.id', $budget->id)
        ->assertJsonPath('data.budget.limit_amount', 900000)
        ->assertJsonPath('data.budget.category_id', $this->category->id)
        ->assertJsonPath('data.budget.wallet_id', $this->wallet->id)
        ->assertJsonPath('data.budget.year', 2026)
        ->assertJsonPath('data.budget.month', 12);

    expect($budget->refresh()->limit_amount)->toBe(900000)
        ->and(Budget::query()->count())->toBe(1);
});

it('menolak konfirmasi berulang draft anggaran tanpa membuat atau mengubah anggaran lagi', function () {
    $draft = createBudgetDraftSeed($this->user, $this->conversation);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft ini sudah dikonfirmasi.')
        ->assertJsonPath('data.draft.status', 'confirmed');

    expect(Budget::query()->count())->toBe(1);

    $budget = Budget::query()->sole();
    $updateDraft = updateBudgetDraftSeed($this->user, $this->conversation, $budget, 650000);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$updateDraft->public_id}/confirm")
        ->assertOk();

    $budget->update(['limit_amount' => 700000]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$updateDraft->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft ini sudah dikonfirmasi.');

    expect($budget->refresh()->limit_amount)->toBe(700000);
});

it('menolak konfirmasi, perubahan, dan pembatalan pada draft anggaran kedaluwarsa atau dibatalkan', function () {
    $expired = createBudgetDraftSeed($this->user, $this->conversation);
    $expired->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$expired->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft sudah kedaluwarsa. Silakan buat draft baru.');

    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$expired->public_id}", ['limit_amount' => 600000])
        ->assertStatus(409);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$expired->public_id}/cancel")
        ->assertStatus(409);

    $cancelled = createBudgetDraftSeed($this->user, $this->conversation, ['wallet' => null]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$cancelled->public_id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$cancelled->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft ini sudah dibatalkan.');

    expect(Budget::query()->count())->toBe(0);
});

it('memvalidasi ulang kategori, dompet, dan duplikasi saat konfirmasi draft anggaran', function () {
    $draft = createBudgetDraftSeed($this->user, $this->conversation);

    $this->user->budgets()->create([
        'category_id' => $this->category->id,
        'wallet_id' => $this->wallet->id,
        'year' => 2026,
        'month' => 12,
        'limit_amount' => 300000,
    ]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('month');

    expect($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and(Budget::query()->count())->toBe(1);
});

it('menolak parameter tidak valid, duplikasi, dan data pengguna lain saat membuat draft anggaran', function () {
    $service = app(SmartActionDraftService::class);

    $this->user->budgets()->create([
        'category_id' => $this->category->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 300000,
    ]);

    $invalidCreates = [
        ['category' => null, 'wallet' => null, 'year' => 2026, 'month' => 12, 'limit_amount' => 100000],
        ['category' => 'Gaji', 'wallet' => 'Dompet Utama', 'year' => 2026, 'month' => 12, 'limit_amount' => 100000],
        ['category' => 'Rahasia', 'wallet' => 'Dompet Utama', 'year' => 2026, 'month' => 12, 'limit_amount' => 100000],
        ['category' => 'Makan', 'wallet' => 'Dompet Lain', 'year' => 2026, 'month' => 12, 'limit_amount' => 100000],
        ['category' => 'Makan', 'wallet' => null, 'year' => 2026, 'month' => 11, 'limit_amount' => 400000],
        ['category' => 'Makan', 'wallet' => 'Dompet Utama', 'year' => 2026, 'month' => 12, 'limit_amount' => 0],
        ['category' => 'Makan', 'wallet' => 'Dompet Utama', 'year' => 2026, 'month' => 12, 'limit_amount' => 9000000000001],
        ['category' => 'Makan', 'wallet' => 'Dompet Utama', 'year' => 2026, 'month' => 13, 'limit_amount' => 100000],
    ];

    foreach ($invalidCreates as $payload) {
        expect(fn () => $service->createBudgetDraft($this->user, $this->conversation, $payload))
            ->toThrow(FinancialToolException::class);
    }

    $otherBudget = $this->other->budgets()->create([
        'category_id' => $this->otherCategory->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 12,
        'limit_amount' => 200000,
    ]);

    expect(fn () => $service->createUpdateBudgetDraft($this->user, $this->conversation, [
        'budget_id' => $otherBudget->id,
        'limit_amount' => 300000,
    ]))->toThrow(FinancialToolException::class);

    expect(SmartActionDraft::query()->count())->toBe(0);
});

it('mengisolasi draft anggaran antar-pengguna untuk semua endpoint', function () {
    $draft = createBudgetDraftSeed($this->user, $this->conversation);

    $this->actingAs($this->other)->getJson("/api/ai/smart-actions/{$draft->public_id}")->assertNotFound();
    $this->actingAs($this->other)->patchJson("/api/ai/smart-actions/{$draft->public_id}", ['limit_amount' => 1000])->assertNotFound();
    $this->actingAs($this->other)->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")->assertNotFound();
    $this->actingAs($this->other)->postJson("/api/ai/smart-actions/{$draft->public_id}/cancel")->assertNotFound();

    expect($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and(Budget::query()->count())->toBe(0);
});

it('me-rollback anggaran dan status draft bila penyimpanan gagal', function () {
    $draft = createBudgetDraftSeed($this->user, $this->conversation);

    $real = new BudgetService;
    $this->mock(BudgetService::class, function ($mock) use ($real) {
        $mock->shouldReceive('create')->once()->andReturnUsing(function ($user, $data) use ($real) {
            $real->create($user, $data);

            throw new RuntimeException('Simulasi kegagalan simpan anggaran.');
        });
    });

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(500);

    expect(Budget::query()->count())->toBe(0)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->confirmed_at)->toBeNull()
        ->and($draft->budget_id)->toBeNull();
});

it('me-rollback perubahan anggaran dan status draft bila update gagal', function () {
    $budget = $this->user->budgets()->create([
        'category_id' => $this->category->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 12,
        'limit_amount' => 500000,
    ]);
    $draft = updateBudgetDraftSeed($this->user, $this->conversation, $budget, 900000);

    $real = new BudgetService;
    $this->mock(BudgetService::class, function ($mock) use ($real) {
        $mock->shouldReceive('update')->once()->andReturnUsing(function ($budget, $data) use ($real) {
            $real->update($budget, $data);

            throw new RuntimeException('Simulasi kegagalan update anggaran.');
        });
    });

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(500);

    expect($budget->refresh()->limit_amount)->toBe(500000)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->confirmed_at)->toBeNull();
});

it('menyiapkan draft pembuatan anggaran lewat Gemini tanpa mutasi database', function () {
    $captured = budgetFcFakeGemini([
        budgetFcFunctionCallResponse([[
            'name' => 'create_budget_draft',
            'args' => [
                'category' => 'Makan',
                'year' => 2026,
                'month' => 12,
                'limit_amount' => 600000,
            ],
        ]]),
        budgetFcTextResponse('Saya sudah menyiapkan draft anggaran Makan Desember 2026 sebesar Rp600.000. Silakan periksa dan konfirmasi.'),
    ]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
            'content' => 'Buatkan anggaran makan Desember 2026 sebesar 600 ribu',
            'client_message_id' => 'budget-create-1',
        ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.action_type', 'create_budget')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.status', 'pending')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.limit_amount', 600000);

    expect($captured->count())->toBe(2)
        ->and(Budget::query()->count())->toBe(0)
        ->and(SmartActionDraft::query()->count())->toBe(1);
});

it('menyiapkan draft perubahan anggaran lewat Gemini tanpa mutasi database dan idempoten', function () {
    $budget = $this->user->budgets()->create([
        'category_id' => $this->category->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 12,
        'limit_amount' => 600000,
    ]);

    budgetFcFakeGemini([
        budgetFcFunctionCallResponse([[
            'name' => 'update_budget_draft',
            'args' => [
                'category' => 'Makan',
                'year' => 2026,
                'month' => 12,
                'limit_amount' => 850000,
            ],
        ]]),
        budgetFcTextResponse('Draft perubahan batas anggaran Makan Desember 2026 menjadi Rp850.000 sudah disiapkan. Silakan konfirmasi.'),
    ]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
            'content' => 'Ubah anggaran makan Desember 2026 jadi 850 ribu',
            'client_message_id' => 'budget-update-1',
        ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.action_type', 'update_budget')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.budget_id', $budget->id)
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.limit_amount', 850000);

    expect($budget->refresh()->limit_amount)->toBe(600000)
        ->and(SmartActionDraft::query()->count())->toBe(1);

    // Retry dengan client_message_id yang sama tidak membuat draft baru.
    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
            'content' => 'Ubah anggaran makan Desember 2026 jadi 850 ribu',
            'client_message_id' => 'budget-update-1',
        ])
        ->assertOk();

    expect(SmartActionDraft::query()->count())->toBe(1)
        ->and(AiMessage::query()->where('conversation_id', $this->conversation->id)->count())->toBe(2);
});

it('registry dan system prompt mempertahankan tool 4G-A serta menambahkan tool anggaran', function () {
    $names = app(SmartActionToolRegistry::class)->names();
    $prompt = app(AiSystemPrompt::class)->text();

    expect($names)->toBe([
        'create_transaction_draft',
        'create_budget_draft',
        'update_budget_draft',
        'create_wallet_goal_draft',
        'update_wallet_goal_draft',
    ])
        ->and($prompt)->toContain('create_transaction_draft')
        ->and($prompt)->toContain('create_budget_draft')
        ->and($prompt)->toContain('update_budget_draft');
});
