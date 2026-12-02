<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5174', 'Accept' => 'application/json']);
    $this->u = User::factory()->create();
    $this->w = $this->u->wallets()->create([
        'name' => 'Dompet Utama',
        'type' => 'cash',
        'opening_balance' => 100000,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
    ]);
    $this->makan = $this->u->categories()->create(['name' => 'Makan', 'type' => 'expense']);
    $this->transport = $this->u->categories()->create(['name' => 'Transport', 'type' => 'expense']);
    $this->gaji = $this->u->categories()->create(['name' => 'Gaji', 'type' => 'income']);
});

function splitBody(object $t, array $overrides = []): array
{
    return array_merge([
        'wallet_id' => $t->w->id,
        'type' => 'expense',
        'amount' => 30000,
        'transaction_date' => '2026-11-15',
        'notes' => 'Belanja campuran',
        'allocations' => [
            ['category_id' => $t->makan->id, 'amount' => 20000, 'description' => 'Makan siang'],
            ['category_id' => $t->transport->id, 'amount' => 10000, 'description' => 'Ojek'],
        ],
    ], $overrides);
}

it('membuat transaksi split dengan alokasi dan menghitung saldo satu kali', function () {
    $response = $this->actingAs($this->u)
        ->postJson('/api/transactions', splitBody($this))
        ->assertCreated()
        ->assertJsonPath('data.amount', 30000)
        ->assertJsonPath('data.is_split', true)
        ->assertJsonPath('data.category_id', $this->makan->id)
        ->assertJsonCount(2, 'data.allocations');

    $this->getJson("/api/wallets/{$this->w->id}")
        ->assertJsonPath('data.balance', 70000);

    expect(DB::table('transaction_allocations')->where('transaction_id', $response->json('data.id'))->count())->toBe(2);
});

it('menolak total alokasi yang tidak sama dengan nominal induk', function () {
    $body = splitBody($this);
    $body['allocations'][1]['amount'] = 5000;

    $this->actingAs($this->u)
        ->postJson('/api/transactions', $body)
        ->assertStatus(422)
        ->assertJsonValidationErrors('allocations');

    expect($this->u->transactions()->count())->toBe(0);
});

it('menolak split kurang dari dua kategori dan nominal alokasi tidak valid', function () {
    $this->actingAs($this->u)
        ->postJson('/api/transactions', splitBody($this, [
            'allocations' => [
                ['category_id' => $this->makan->id, 'amount' => 30000],
            ],
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('allocations');

    $this->actingAs($this->u)
        ->postJson('/api/transactions', splitBody($this, [
            'allocations' => [
                ['category_id' => $this->makan->id, 'amount' => 0],
                ['category_id' => $this->transport->id, 'amount' => 30000],
            ],
        ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('allocations.0.amount');
});

it('menolak kategori milik user lain dan kategori dengan jenis salah', function () {
    $other = User::factory()->create();
    $foreign = $other->categories()->create(['name' => 'Rahasia', 'type' => 'expense']);

    $body = splitBody($this);
    $body['allocations'][0]['category_id'] = $foreign->id;
    $this->actingAs($this->u)
        ->postJson('/api/transactions', $body)
        ->assertStatus(422)
        ->assertJsonValidationErrors('allocations.0.category_id');

    $body = splitBody($this);
    $body['allocations'][0]['category_id'] = $this->gaji->id;
    $this->actingAs($this->u)
        ->postJson('/api/transactions', $body)
        ->assertStatus(422)
        ->assertJsonValidationErrors('allocations.0.category_id');
});

it('memperbarui alokasi split secara atomik', function () {
    $id = $this->actingAs($this->u)
        ->postJson('/api/transactions', splitBody($this))
        ->json('data.id');

    $this->putJson("/api/transactions/{$id}", [
        'amount' => 45000,
        'allocations' => [
            ['category_id' => $this->makan->id, 'amount' => 15000, 'description' => 'Sarapan'],
            ['category_id' => $this->transport->id, 'amount' => 30000, 'description' => 'Bensin'],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.amount', 45000)
        ->assertJsonPath('data.category_id', $this->makan->id)
        ->assertJsonCount(2, 'data.allocations');

    $this->getJson("/api/wallets/{$this->w->id}")
        ->assertJsonPath('data.balance', 55000);

    expect(DB::table('transaction_allocations')->where('transaction_id', $id)->count())->toBe(2);
});

it('menolak perubahan nominal split tanpa menyertakan alokasi baru', function () {
    $id = $this->actingAs($this->u)
        ->postJson('/api/transactions', splitBody($this))
        ->json('data.id');

    $this->putJson("/api/transactions/{$id}", ['amount' => 40000])
        ->assertStatus(422)
        ->assertJsonValidationErrors('allocations');
});

it('transaksi biasa tidak berubah dan tidak memiliki alokasi', function () {
    $this->actingAs($this->u)
        ->postJson('/api/transactions', [
            'wallet_id' => $this->w->id,
            'category_id' => $this->makan->id,
            'type' => 'expense',
            'amount' => 12000,
            'transaction_date' => '2026-11-15',
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_split', false)
        ->assertJsonCount(0, 'data.allocations');
});

it('laporan kategori dan arus kas menghitung split satu kali', function () {
    $this->actingAs($this->u)
        ->postJson('/api/transactions', splitBody($this));

    $categories = $this->getJson('/api/reports/categories?from=2026-11-01&to=2026-11-30&type=expense')
        ->assertOk()
        ->json('data.by_amount');

    $byId = collect($categories)->keyBy('category_id');
    expect($byId[$this->makan->id]['amount'])->toBe(20000)
        ->and($byId[$this->transport->id]['amount'])->toBe(10000);

    $this->getJson('/api/reports/cashflow?from=2026-11-01&to=2026-11-30&granularity=month')
        ->assertOk()
        ->assertJsonPath('data.0.expense', 30000);

    $this->getJson('/api/reports/summary?from=2026-11-01&to=2026-11-30')
        ->assertOk()
        ->assertJsonPath('data.expense', 30000)
        ->assertJsonPath('data.transaction_count', 1);
});

it('anggaran kategori memakai porsi alokasi, anggaran keseluruhan memakai nominal induk', function () {
    $this->actingAs($this->u);
    $this->postJson('/api/transactions', splitBody($this));

    $categoryBudget = $this->postJson('/api/budgets', [
        'category_id' => $this->transport->id,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 100000,
    ])->assertCreated();

    $this->getJson('/api/budgets/'.$categoryBudget->json('data.id'))
        ->assertOk()
        ->assertJsonPath('data.spent', 10000);

    $overallBudget = $this->postJson('/api/budgets', [
        'wallet_id' => $this->w->id,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 100000,
    ])->assertCreated();

    $this->getJson('/api/budgets/'.$overallBudget->json('data.id'))
        ->assertOk()
        ->assertJsonPath('data.spent', 30000);
});

it('dashboard mengelompokkan split per kategori tanpa menggandakan total', function () {
    $this->actingAs($this->u);
    $this->postJson('/api/transactions', splitBody($this));

    $response = $this->getJson('/api/dashboard?month=2026-11')->assertOk();

    $byId = collect($response->json('data.expense_by_category'))->keyBy('category_id');
    expect($byId[$this->makan->id]['amount'])->toBe(20000)
        ->and($byId[$this->transport->id]['amount'])->toBe(10000)
        ->and($response->json('data.expense'))->toBe(30000);
});

it('hapus dan restore split tetap konsisten', function () {
    $id = $this->actingAs($this->u)
        ->postJson('/api/transactions', splitBody($this))
        ->json('data.id');

    $this->deleteJson("/api/transactions/{$id}")->assertNoContent();
    $this->getJson("/api/wallets/{$this->w->id}")->assertJsonPath('data.balance', 100000);

    $this->postJson("/api/transactions/{$id}/restore")
        ->assertOk()
        ->assertJsonPath('data.is_split', true)
        ->assertJsonCount(2, 'data.allocations');

    $this->getJson("/api/wallets/{$this->w->id}")->assertJsonPath('data.balance', 70000);
});
