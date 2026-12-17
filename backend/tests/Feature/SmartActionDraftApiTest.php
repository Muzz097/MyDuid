<?php

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\SmartActionDraft;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\SmartActionDraftService;
use App\Services\TransactionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
});

afterEach(function () {
    Carbon::setTestNow();
});

function smartActionDraftSeed(User $user, AiConversation $conversation, array $overrides = []): SmartActionDraft
{
    return app(SmartActionDraftService::class)->createTransactionDraft($user, $conversation, array_merge([
        'type' => 'expense',
        'amount' => 25000,
        'transaction_date' => '2026-12-17',
        'category' => 'Makan',
        'wallet' => 'Dompet Utama',
        'notes' => 'Makan siang',
    ], $overrides));
}

it('membuat draft transaksi pending tanpa membuat transaksi', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    expect($draft->public_id)->not->toBe('')
        ->and($draft->public_id)->not->toMatch('/^\d+$/')
        ->and($draft->user_id)->toBe($this->user->id)
        ->and($draft->conversation_id)->toBe($this->conversation->id)
        ->and($draft->action_type)->toBe(SmartActionDraft::ACTION_CREATE_TRANSACTION)
        ->and($draft->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->payload)->toBe([
            'type' => 'expense',
            'amount' => 25000,
            'transaction_date' => '2026-12-17',
            'category_id' => $this->category->id,
            'wallet_id' => $this->wallet->id,
            'notes' => 'Makan siang',
        ])
        ->and($draft->expires_at)->not->toBeNull()
        ->and($draft->confirmed_at)->toBeNull()
        ->and($draft->cancelled_at)->toBeNull()
        ->and($draft->transaction_id)->toBeNull()
        ->and(Transaction::query()->count())->toBe(0)
        ->and(app(BalanceService::class)->forWallet($this->wallet))->toBe(100000);
});

it('menyajikan detail draft hanya untuk pemiliknya', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    $this->getJson("/api/ai/smart-actions/{$draft->public_id}")->assertUnauthorized();

    $this->actingAs($this->user)
        ->getJson("/api/ai/smart-actions/{$draft->public_id}")
        ->assertOk()
        ->assertJsonPath('data.id', $draft->public_id)
        ->assertJsonPath('data.action_type', 'create_transaction')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.payload.type', 'expense')
        ->assertJsonPath('data.payload.amount', 25000)
        ->assertJsonPath('data.payload.transaction_date', '2026-12-17')
        ->assertJsonPath('data.payload.category_id', $this->category->id)
        ->assertJsonPath('data.payload.wallet_id', $this->wallet->id)
        ->assertJsonPath('data.payload.notes', 'Makan siang')
        ->assertJsonPath('data.category.name', 'Makan')
        ->assertJsonPath('data.wallet.name', 'Dompet Utama')
        ->assertJsonMissingPath('data.user_id');

    $this->actingAs($this->other)
        ->getJson("/api/ai/smart-actions/{$draft->public_id}")
        ->assertNotFound();
});

it('memperbarui draft pending dan memvalidasi seluruh field', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$draft->public_id}", [
            'amount' => 30000,
            'notes' => 'Makan malam',
            'category_id' => $this->category->id,
            'wallet_id' => $this->wallet->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.payload.amount', 30000)
        ->assertJsonPath('data.payload.notes', 'Makan malam');

    expect(Transaction::query()->count())->toBe(0);

    $invalidPayloads = [
        [['amount' => 0], 'amount'],
        [['amount' => 25000.5], 'amount'],
        [['amount' => 'seribu'], 'amount'],
        [['type' => 'transfer'], 'type'],
        [['transaction_date' => '2026-12-19'], 'transaction_date'],
        [['transaction_date' => '17-12-2026'], 'transaction_date'],
        [['category_id' => $this->otherCategory->id], 'category_id'],
        [['wallet_id' => $this->otherWallet->id], 'wallet_id'],
        [['category_id' => $this->incomeCategory->id], 'category_id'],
        [['notes' => str_repeat('a', 501)], 'notes'],
    ];

    foreach ($invalidPayloads as [$payload, $field]) {
        $this->actingAs($this->user)
            ->patchJson("/api/ai/smart-actions/{$draft->public_id}", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    expect($draft->refresh()->payload['amount'])->toBe(30000)
        ->and(Transaction::query()->count())->toBe(0);
});

it('memvalidasi ulang dompet dan kategori saat konfirmasi', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);
    $this->wallet->update(['is_active' => false]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('wallet_id');

    expect(Transaction::query()->count())->toBe(0)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->confirmed_at)->toBeNull();
});

it('mengonfirmasi draft pengeluaran menjadi satu transaksi', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    $response = $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.draft.id', $draft->public_id)
        ->assertJsonPath('data.draft.status', 'confirmed')
        ->assertJsonPath('data.transaction.type', 'expense')
        ->assertJsonPath('data.transaction.amount', 25000)
        ->assertJsonPath('data.transaction.transaction_date', '2026-12-17')
        ->assertJsonPath('data.transaction.notes', 'Makan siang')
        ->assertJsonPath('data.transaction.wallet_id', $this->wallet->id)
        ->assertJsonPath('data.transaction.category_id', $this->category->id)
        ->assertJsonPath('data.transaction.wallet.name', 'Dompet Utama')
        ->assertJsonPath('data.transaction.category.name', 'Makan');

    $transaction = Transaction::query()->sole();

    expect($transaction->user_id)->toBe($this->user->id)
        ->and($transaction->amount)->toBe(25000)
        ->and($response->json('data.draft.transaction_id'))->toBe($transaction->id)
        ->and($response->json('data.draft.confirmed_at'))->not->toBeNull()
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_CONFIRMED)
        ->and(app(BalanceService::class)->forWallet($this->wallet))->toBe(75000);
});

it('mengonfirmasi draft pemasukan dengan kategori pemasukan', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation, [
        'type' => 'income',
        'amount' => 500000,
        'category' => 'Gaji',
        'notes' => 'Gaji bulanan',
    ]);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.draft.status', 'confirmed')
        ->assertJsonPath('data.transaction.type', 'income')
        ->assertJsonPath('data.transaction.amount', 500000)
        ->assertJsonPath('data.transaction.category_id', $this->incomeCategory->id);

    expect(Transaction::query()->count())->toBe(1)
        ->and(Transaction::query()->sole()->type)->toBe('income')
        ->and(app(BalanceService::class)->forWallet($this->wallet))->toBe(600000);
});

it('menolak konfirmasi berulang tanpa membuat transaksi kedua', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertOk();

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft ini sudah dikonfirmasi.')
        ->assertJsonPath('data.draft.status', 'confirmed');

    expect(Transaction::query()->count())->toBe(1)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_CONFIRMED);
});

it('menandai draft kedaluwarsa dan menolak konfirmasi, perubahan, serta pembatalan', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);
    $draft->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft sudah kedaluwarsa. Silakan buat draft baru.');

    expect(Transaction::query()->count())->toBe(0)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_EXPIRED)
        ->and($draft->confirmed_at)->toBeNull();

    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$draft->public_id}", ['amount' => 30000])
        ->assertStatus(409);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/cancel")
        ->assertStatus(409);

    $this->actingAs($this->user)
        ->getJson("/api/ai/smart-actions/{$draft->public_id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'expired');
});

it('membatalkan draft pending dan menolak konfirmasi setelahnya', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    expect($draft->refresh()->cancelled_at)->not->toBeNull()
        ->and(Transaction::query()->count())->toBe(0);

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Draft ini sudah dibatalkan.');

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/cancel")
        ->assertStatus(409);

    $this->actingAs($this->user)
        ->patchJson("/api/ai/smart-actions/{$draft->public_id}", ['amount' => 30000])
        ->assertStatus(409);

    expect(Transaction::query()->count())->toBe(0);
});

it('me-rollback transaksi dan status draft bila penyimpanan gagal', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    $real = new TransactionService;
    $this->mock(TransactionService::class, function ($mock) use ($real) {
        $mock->shouldReceive('create')->once()->andReturnUsing(function ($user, $data) use ($real) {
            $real->create($user, $data);

            throw new RuntimeException('Simulasi kegagalan setelah insert.');
        });
    });

    $this->actingAs($this->user)
        ->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")
        ->assertStatus(500);

    expect(Transaction::query()->count())->toBe(0)
        ->and($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and($draft->confirmed_at)->toBeNull()
        ->and($draft->transaction_id)->toBeNull();
});

it('mengisolasi draft antar-pengguna untuk semua endpoint', function () {
    $draft = smartActionDraftSeed($this->user, $this->conversation);

    $this->actingAs($this->other)->getJson("/api/ai/smart-actions/{$draft->public_id}")->assertNotFound();
    $this->actingAs($this->other)->patchJson("/api/ai/smart-actions/{$draft->public_id}", ['amount' => 1])->assertNotFound();
    $this->actingAs($this->other)->postJson("/api/ai/smart-actions/{$draft->public_id}/confirm")->assertNotFound();
    $this->actingAs($this->other)->postJson("/api/ai/smart-actions/{$draft->public_id}/cancel")->assertNotFound();

    expect($draft->refresh()->status)->toBe(SmartActionDraft::STATUS_PENDING)
        ->and(Transaction::query()->count())->toBe(0);
});

it('menolak kategori atau dompet milik pengguna lain saat membuat draft', function () {
    $service = app(SmartActionDraftService::class);

    expect(fn () => $service->createTransactionDraft($this->user, $this->conversation, [
        'type' => 'expense',
        'amount' => 25000,
        'transaction_date' => '2026-12-17',
        'category' => 'Rahasia',
        'wallet' => 'Dompet Utama',
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $service->createTransactionDraft($this->user, $this->conversation, [
        'type' => 'expense',
        'amount' => 25000,
        'transaction_date' => '2026-12-17',
        'category' => 'Makan',
        'wallet' => 'Dompet Lain',
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $service->createTransactionDraft($this->user, $this->otherConversation, [
        'type' => 'expense',
        'amount' => 25000,
        'transaction_date' => '2026-12-17',
        'category' => 'Makan',
        'wallet' => 'Dompet Utama',
    ]))->toThrow(FinancialToolException::class);

    expect(SmartActionDraft::query()->count())->toBe(0)
        ->and(Transaction::query()->count())->toBe(0);
});

it('menolak nominal dan field wajib yang tidak valid pada pembuatan draft', function () {
    $service = app(SmartActionDraftService::class);

    $base = [
        'type' => 'expense',
        'amount' => 25000,
        'transaction_date' => '2026-12-17',
        'category' => 'Makan',
        'wallet' => 'Dompet Utama',
    ];

    $invalid = [
        ['amount' => 0],
        ['amount' => -5],
        ['amount' => 25000.5],
        ['amount' => 'bukan angka'],
        ['type' => 'transfer'],
        ['transaction_date' => '2026-12-19'],
        ['transaction_date' => '17/12/2026'],
        ['category' => 'Tidak Ada'],
        ['category' => 'Gaji'],
        ['wallet' => 'Tidak Ada'],
    ];

    foreach ($invalid as $override) {
        expect(fn () => $service->createTransactionDraft(
            $this->user,
            $this->conversation,
            array_merge($base, $override),
        ))->toThrow(FinancialToolException::class);
    }

    expect(SmartActionDraft::query()->count())->toBe(0)
        ->and(Transaction::query()->count())->toBe(0);
});
