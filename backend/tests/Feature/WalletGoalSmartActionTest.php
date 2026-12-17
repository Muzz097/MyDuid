<?php

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\SmartActionDraft;
use App\Models\User;
use App\Models\WalletGoal;
use App\Services\AiSystemPrompt;
use App\Services\SmartActionDraftService;
use App\Services\WalletGoalService;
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

    $this->savingsWallet = $this->user->wallets()->create([
        'name' => 'Dana Darurat',
        'type' => 'bank',
        'group' => 'savings',
        'opening_balance' => 1500000,
        'icon_type' => 'preset',
        'icon_key' => 'bank',
        'is_active' => true,
    ]);
    $this->dailyWallet = $this->user->wallets()->create([
        'name' => 'Dompet Harian',
        'type' => 'cash',
        'group' => 'daily',
        'opening_balance' => 250000,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
        'is_active' => true,
    ]);
    $this->incomeCategory = $this->user->categories()->create([
        'name' => 'Gaji',
        'type' => 'income',
        'icon_key' => 'salary',
    ]);
    $this->conversation = $this->user->aiConversations()->create(['title' => 'Percakapan baru']);

    $this->otherSavingsWallet = $this->other->wallets()->create([
        'name' => 'Tabungan Rahasia',
        'type' => 'bank',
        'group' => 'savings',
        'opening_balance' => 500000,
        'icon_type' => 'preset',
        'icon_key' => 'bank',
        'is_active' => true,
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

function createWalletGoalDraftSeed(User $user, AiConversation $conversation, array $overrides = []): SmartActionDraft
{
    return app(SmartActionDraftService::class)->createWalletGoalDraft($user, $conversation, array_merge([
        'wallet' => 'Dana Darurat',
        'name' => 'Dana Darurat 6 Bulan',
        'target_amount' => 10000000,
        'deadline' => '2027-06-30',
    ], $overrides));
}

function updateWalletGoalDraftSeed(User $user, AiConversation $conversation, array $overrides = []): SmartActionDraft
{
    return app(SmartActionDraftService::class)->createUpdateWalletGoalDraft($user, $conversation, array_merge([
        'wallet' => 'Dana Darurat',
        'name' => 'Dana Darurat Baru',
        'target_amount' => 12000000,
    ], $overrides));
}

function goalFcGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-fc-test:generateContent';
}

function goalFcFunctionCallResponse(array $calls): array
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

function goalFcTextResponse(string $text): array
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

function goalFcFakeGemini(array $responses): ArrayObject
{
    $url = goalFcGeminiUrl();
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

it('membuat draft goal tabungan pending tanpa membuat WalletGoal', function () {
    $draft = createWalletGoalDraftSeed($this->user, $this->conversation);

    expect($draft->public_id)->not->toBe('')
        ->and($draft->user_id)->toBe($this->user->id)
        ->and($draft->conversation_id)->toBe($this->conversation->id)
        ->and($draft->action_type)->toBe(SmartActionDraft::ACTION_CREATE_WALLET_GOAL)
        ->and($draft->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->payload)->toBe([
            'wallet_id' => $this->savingsWallet->id,
            'name' => 'Dana Darurat 6 Bulan',
            'target_amount' => 10000000,
            'deadline' => '2027-06-30',
        ])
        ->and($draft->wallet_goal_id)->toBeNull()
        ->and(WalletGoal::query()->count())->toBe(0);

    $this->actingAs($this->user)
        ->getJson("/api/ai/smart-actions/{$draft->public_id}")
        ->assertOk()
        ->assertJsonPath('data.action_type', 'create_wallet_goal')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.payload.wallet_id', $this->savingsWallet->id)
        ->assertJsonPath('data.payload.name', 'Dana Darurat 6 Bulan')
        ->assertJsonPath('data.payload.target_amount', 10000000)
        ->assertJsonPath('data.payload.deadline', '2027-06-30')
        ->assertJsonPath('data.wallet.name', 'Dana Darurat')
        ->assertJsonPath('data.wallet.group', 'savings');
});

it('menghitung starting_amount dari saldo aktual dompet ketika konfirmasi dan mengembalikan WalletGoalResource', function () {
    $draft = createWalletGoalDraftSeed($this->user, $this->conversation);

    // Tambah pemasukan setelah draft dibuat; starting_amount harus dihitung saat konfirmasi.
    $this->user->transactions()->create([
        'wallet_id' => $this->savingsWallet->id,
        'category_id' => $this->incomeCategory->id,
        'type' => 'income',
        'transaction_date' => '2026-12-17',
        'amount' => 1000000,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.draft.id', $draft->public_id)
        ->assertJsonPath('data.draft.status', 'confirmed')
        ->assertJsonPath('data.wallet_goal.wallet_id', $this->savingsWallet->id)
        ->assertJsonPath('data.wallet_goal.name', 'Dana Darurat 6 Bulan')
        ->assertJsonPath('data.wallet_goal.target_amount', 10000000)
        ->assertJsonPath('data.wallet_goal.starting_amount', 2500000)
        ->assertJsonPath('data.wallet_goal.balance', 2500000)
        ->assertJsonPath('data.wallet_goal.percent', 25)
        ->assertJsonPath('data.wallet_goal.remaining', 7500000)
        ->assertJsonPath('data.wallet_goal.achieved', false)
        ->assertJsonPath('data.wallet_goal.deadline', '2027-06-30')
        ->assertJsonPath('data.wallet_goal.wallet.name', 'Dana Darurat');

    $goal = WalletGoal::query()->sole();

    expect($goal->user_id)->toBe($this->user->id)
        ->and($goal->starting_amount)->toBe(2500000)
        ->and($response->json('data.draft.wallet_goal_id'))->toBe($goal->id)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_CONFIRMED)
        ->and($draft->wallet_goal_id)->toBe($goal->id);
});

it('menolak dompet non-savings, milik user lain, sudah punya goal, target tidak valid, dan deadline lewat', function () {
    $service = app(SmartActionDraftService::class);

    $invalidCreates = [
        ['wallet' => 'Dompet Harian', 'name' => 'Goal Harian', 'target_amount' => 1000000],
        ['wallet' => 'Tabungan Rahasia', 'name' => 'Goal Lain', 'target_amount' => 1000000],
        ['wallet' => 'Dana Darurat', 'name' => 'Target Nol', 'target_amount' => 0],
        ['wallet' => 'Dana Darurat', 'name' => 'Target Terlalu Besar', 'target_amount' => 9000000000001],
        ['wallet' => 'Dana Darurat', 'name' => 'Deadline Hari Ini', 'target_amount' => 1000000, 'deadline' => '2026-12-17'],
        ['wallet' => 'Dana Darurat', 'name' => 'Deadline Lewat', 'target_amount' => 1000000, 'deadline' => '2026-12-16'],
        ['wallet' => 'Dana Darurat', 'name' => 'Deadline Format Salah', 'target_amount' => 1000000, 'deadline' => '30-12-2026'],
    ];

    foreach ($invalidCreates as $payload) {
        expect(fn () => $service->createWalletGoalDraft($this->user, $this->conversation, $payload))
            ->toThrow(FinancialToolException::class);
    }

    // Dompet yang sudah memiliki goal ditolak.
    $this->user->walletGoals()->create([
        'wallet_id' => $this->savingsWallet->id,
        'name' => 'Existing Goal',
        'target_amount' => 5000000,
        'starting_amount' => 1500000,
    ]);

    expect(fn () => $service->createWalletGoalDraft($this->user, $this->conversation, [
        'wallet' => 'Dana Darurat',
        'name' => 'Goal Kedua',
        'target_amount' => 3000000,
    ]))->toThrow(FinancialToolException::class);

    expect(SmartActionDraft::query()->count())->toBe(0);
});

it('membuat dan mengonfirmasi draft perubahan goal tanpa mengubah starting_amount dan menjaga progres aktual', function () {
    $goal = $this->user->walletGoals()->create([
        'wallet_id' => $this->savingsWallet->id,
        'name' => 'Dana Darurat Awal',
        'target_amount' => 10000000,
        'starting_amount' => 1500000,
        'deadline' => '2027-06-30',
    ]);

    $draft = updateWalletGoalDraftSeed($this->user, $this->conversation, [
        'name' => 'Dana Darurat 12 Bulan',
        'target_amount' => 15000000,
        'deadline' => '2027-12-31',
    ]);

    expect($draft->action_type)->toBe(SmartActionDraft::ACTION_UPDATE_WALLET_GOAL)
        ->and($draft->wallet_goal_id)->toBe($goal->id)
        ->and($goal->refresh()->name)->toBe('Dana Darurat Awal')
        ->and($goal->target_amount)->toBe(10000000);

    // PATCH hanya mengubah field yang diizinkan dan memvalidasi ulang.
    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$draft->public_id}", [
            'target_amount' => 6000000,
            'starting_amount' => 9999999,
        ])
        ->assertOk()
        ->assertJsonPath('data.payload.target_amount', 6000000)
        ->assertJsonPath('data.payload.name', 'Dana Darurat 12 Bulan');

    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$draft->public_id}", ['target_amount' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('target_amount');

    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$draft->public_id}", ['deadline' => '2026-12-16'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deadline');

    // Goal belum berubah sebelum konfirmasi.
    expect($goal->refresh()->target_amount)->toBe(10000000);

    // Tambah saldo untuk memastikan progress dihitung dari saldo aktual, sementara starting_amount tetap.
    $this->user->transactions()->create([
        'wallet_id' => $this->savingsWallet->id,
        'category_id' => $this->incomeCategory->id,
        'type' => 'income',
        'transaction_date' => '2026-12-17',
        'amount' => 1500000,
    ]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.draft.status', 'confirmed')
        ->assertJsonPath('data.wallet_goal.id', $goal->id)
        ->assertJsonPath('data.wallet_goal.name', 'Dana Darurat 12 Bulan')
        ->assertJsonPath('data.wallet_goal.target_amount', 6000000)
        ->assertJsonPath('data.wallet_goal.starting_amount', 1500000)
        ->assertJsonPath('data.wallet_goal.balance', 3000000)
        ->assertJsonPath('data.wallet_goal.percent', 50)
        ->assertJsonPath('data.wallet_goal.remaining', 3000000);

    expect($goal->refresh()->starting_amount)->toBe(1500000)
        ->and($goal->target_amount)->toBe(6000000);
});

it('menolak draft update untuk goal yang tidak ada atau bukan milik pengguna', function () {
    $service = app(SmartActionDraftService::class);

    // Dompet Tabungan belum punya goal.
    expect(fn () => $service->createUpdateWalletGoalDraft($this->user, $this->conversation, [
        'wallet' => 'Dana Darurat',
        'target_amount' => 5000000,
    ]))->toThrow(FinancialToolException::class);

    // Dompet Tabungan milik user lain yang punya goal.
    $this->other->walletGoals()->create([
        'wallet_id' => $this->otherSavingsWallet->id,
        'name' => 'Goal Orang Lain',
        'target_amount' => 5000000,
        'starting_amount' => 500000,
    ]);

    expect(fn () => $service->createUpdateWalletGoalDraft($this->user, $this->conversation, [
        'wallet' => 'Tabungan Rahasia',
        'target_amount' => 6000000,
    ]))->toThrow(FinancialToolException::class);
});

it('menolak konfirmasi berulang, draft kedaluwarsa, draft dibatalkan, serta menjaga isolasi antar pengguna', function () {
    $draft = createWalletGoalDraftSeed($this->user, $this->conversation);

    // Isolasi antar-pengguna.
    $this->actingAs($this->other)->getJson("/api/ai/smart-actions/{$draft->public_id}")->assertNotFound();
    $this->actingAs($this->other)->patchJson("/api/ai/smart-actions/{$draft->public_id}", ['target_amount' => 5000])->assertNotFound();
    $this->actingAs($this->other)->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")->assertNotFound();
    $this->actingAs($this->other)->postJson("/api/ai/smart-actions/{$draft->public_id}/cancel")->assertNotFound();

    // Konfirmasi sukses lalu konfirmasi ulang ditolak.
    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft ini sudah dikonfirmasi.');

    expect(WalletGoal::query()->count())->toBe(1);

    // Expired draft.
    $secondSavings = $this->user->wallets()->create([
        'name' => 'Tabungan Liburan',
        'type' => 'bank',
        'group' => 'savings',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'bank',
        'is_active' => true,
    ]);

    $expired = createWalletGoalDraftSeed($this->user, $this->conversation, ['wallet' => 'Tabungan Liburan']);
    $expired->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$expired->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft sudah kedaluwarsa. Silakan buat draft baru.');

    // Cancelled draft.
    $cancelled = createWalletGoalDraftSeed($this->user, $this->conversation, ['wallet' => 'Tabungan Liburan']);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$cancelled->public_id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$cancelled->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft ini sudah dibatalkan.');

    expect(WalletGoal::query()->where('wallet_id', $secondSavings->id)->count())->toBe(0);
});

it('mencegah dua draft create untuk dompet yang sama menghasilkan dua goal', function () {
    $draftA = createWalletGoalDraftSeed($this->user, $this->conversation, ['name' => 'Goal A']);
    $draftB = createWalletGoalDraftSeed($this->user, $this->conversation, ['name' => 'Goal B']);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draftA->public_id}/confirm")
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draftB->public_id}/confirm")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('wallet_id');

    expect(WalletGoal::query()->count())->toBe(1)
        ->and($draftB->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING);
});

it('me-rollback goal dan status draft bila penyimpanan gagal', function () {
    $draft = createWalletGoalDraftSeed($this->user, $this->conversation);

    $real = app(WalletGoalService::class);
    $this->mock(WalletGoalService::class, function ($mock) use ($real) {
        $mock->shouldReceive('create')->once()->andReturnUsing(function ($user, $wallet, $data) use ($real) {
            $real->create($user, $wallet, $data);

            throw new RuntimeException('Simulasi kegagalan simpan goal.');
        });
    });

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(500);

    expect(WalletGoal::query()->count())->toBe(0)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->confirmed_at)->toBeNull()
        ->and($draft->wallet_goal_id)->toBeNull();
});

it('menyiapkan draft create goal lewat Gemini tanpa mutasi database', function () {
    $captured = goalFcFakeGemini([
        goalFcFunctionCallResponse([[
            'name' => 'create_wallet_goal_draft',
            'args' => [
                'wallet' => 'Dana Darurat',
                'name' => 'Dana Darurat',
                'target_amount' => 10000000,
                'deadline' => '2027-06-30',
            ],
        ]]),
        goalFcTextResponse('Draft goal tabungan Dana Darurat sebesar Rp10.000.000 sudah disiapkan. Silakan periksa dan konfirmasi.'),
    ]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
            'content' => 'Buatkan goal tabungan Dana Darurat target 10 juta sampai 30 Juni 2027',
            'client_message_id' => 'goal-create-1',
        ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.action_type', 'create_wallet_goal')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.status', 'pending')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.target_amount', 10000000);

    expect($captured->count())->toBe(2)
        ->and(WalletGoal::query()->count())->toBe(0)
        ->and(SmartActionDraft::query()->count())->toBe(1);
});

it('menyiapkan draft update goal lewat Gemini tanpa mutasi database dan idempoten', function () {
    $goal = $this->user->walletGoals()->create([
        'wallet_id' => $this->savingsWallet->id,
        'name' => 'Dana Darurat',
        'target_amount' => 10000000,
        'starting_amount' => 1500000,
    ]);

    goalFcFakeGemini([
        goalFcFunctionCallResponse([[
            'name' => 'update_wallet_goal_draft',
            'args' => [
                'wallet' => 'Dana Darurat',
                'target_amount' => 15000000,
            ],
        ]]),
        goalFcTextResponse('Draft perubahan target goal Dana Darurat menjadi Rp15.000.000 sudah disiapkan. Silakan konfirmasi.'),
    ]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
            'content' => 'Ubah target goal Dana Darurat jadi 15 juta',
            'client_message_id' => 'goal-update-1',
        ])
        ->assertOk()
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.action_type', 'update_wallet_goal')
        ->assertJsonPath('data.assistant_message.metadata.smart_actions.0.payload.target_amount', 15000000);

    expect($goal->refresh()->target_amount)->toBe(10000000)
        ->and(SmartActionDraft::query()->count())->toBe(1);

    // Retry dengan client_message_id yang sama tidak membuat draft baru.
    $this->actingAs($this->user)
        ->postJson("/api/ai/conversations/{$this->conversation->id}/chat", [
            'content' => 'Ubah target goal Dana Darurat jadi 15 juta',
            'client_message_id' => 'goal-update-1',
        ])
        ->assertOk();

    expect(SmartActionDraft::query()->count())->toBe(1)
        ->and(AiMessage::query()->where('conversation_id', $this->conversation->id)->count())->toBe(2);
});

it('registry dan system prompt mempertahankan tool 4G-A dan 4G-B serta menambahkan tool goal', function () {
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
        ->and($prompt)->toContain('update_budget_draft')
        ->and($prompt)->toContain('create_wallet_goal_draft')
        ->and($prompt)->toContain('update_wallet_goal_draft');
});
