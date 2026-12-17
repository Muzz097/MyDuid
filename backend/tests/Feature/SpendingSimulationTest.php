<?php

use App\Exceptions\FinancialToolException;
use App\Models\AiConversation;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BalanceService;
use App\Support\Ai\FinancialTools\FinancialToolRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
    Carbon::setTestNow(Carbon::create(2026, 11, 20, 10, 0, 0, 'Asia/Jakarta'));

    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
    $this->registry = app(FinancialToolRegistry::class);

    config([
        'ai.provider' => 'gemini',
        'ai.gemini.api_key' => 'test-gemini-key',
        'ai.gemini.model' => 'gemini-simulation-test',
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
 * @return array<string, mixed>
 */
function spendingSimSeed(User $user): array
{
    $main = $user->wallets()->create([
        'name' => 'Dompet Utama', 'type' => 'bank', 'opening_balance' => 1_000_000,
        'icon_type' => 'preset', 'icon_key' => 'bank', 'is_active' => true,
    ]);
    $cash = $user->wallets()->create([
        'name' => 'Tunai', 'type' => 'cash', 'opening_balance' => 200_000,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);

    $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);
    $transport = $user->categories()->create(['name' => 'Transportasi', 'type' => 'expense', 'icon_key' => 'transport']);
    $salary = $user->categories()->create(['name' => 'Gaji', 'type' => 'income', 'icon_key' => 'salary']);

    $income = $user->transactions()->create([
        'wallet_id' => $main->id, 'category_id' => $salary->id, 'type' => 'income',
        'amount' => 500_000, 'transaction_date' => '2026-11-01', 'notes' => 'Gaji November',
    ]);
    $expense = $user->transactions()->create([
        'wallet_id' => $main->id, 'category_id' => $food->id, 'type' => 'expense',
        'amount' => 200_000, 'transaction_date' => '2026-11-05', 'notes' => 'Makan Siang',
    ]);

    $foodBudget = $user->budgets()->create([
        'category_id' => $food->id, 'year' => 2026, 'month' => 11, 'limit_amount' => 1_000_000,
    ]);

    return compact('main', 'cash', 'food', 'transport', 'salary', 'income', 'expense', 'foodBudget');
}

function spendingSimOtherUserData(User $other): array
{
    $wallet = $other->wallets()->create([
        'name' => 'Dompet Lain', 'type' => 'cash', 'opening_balance' => 9_999_000,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $category = $other->categories()->create(['name' => 'Kategori Lain', 'type' => 'expense', 'icon_key' => 'other']);

    $other->transactions()->create([
        'wallet_id' => $wallet->id, 'category_id' => $category->id, 'type' => 'expense',
        'amount' => 888_888, 'transaction_date' => '2026-11-05', 'notes' => 'Data pengguna lain',
    ]);

    return compact('wallet', 'category');
}

function spendingSimGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-simulation-test:generateContent';
}

function spendingSimConversationFor(User $user): AiConversation
{
    return $user->aiConversations()->create(['title' => 'Percakapan baru']);
}

/**
 * @return array<string, mixed>
 */
function spendingSimFunctionCallResponse(array $calls): array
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
function spendingSimTextResponse(string $text): array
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
function spendingSimFakeGemini(array $responses): ArrayObject
{
    $url = spendingSimGeminiUrl();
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
function spendingSimFunctionResponses(ClientRequest $request): array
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

it('menghitung dampak pembelian dengan saldo dan anggaran yang mencukupi', function () {
    $seed = spendingSimSeed($this->user);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
        'description' => 'Sepatu',
    ]);

    expect($result['simulation'])->toBeTrue()
        ->and($result['assessment'])->toBe('within_budget')
        ->and($result['input']['amount'])->toBe(100_000)
        ->and($result['input']['category'])->toBe('Makan')
        ->and($result['input']['wallet'])->toBe('Dompet Utama')
        ->and($result['balance_impact']['total_before'])->toBe(1_500_000)
        ->and($result['balance_impact']['total_after_estimate'])->toBe(1_400_000)
        ->and($result['balance_impact']['total_covers_purchase'])->toBeTrue()
        ->and($result['balance_impact']['wallet'])->toBe([
            'name' => 'Dompet Utama',
            'before' => 1_300_000,
            'after_estimate' => 1_200_000,
            'covers_purchase' => true,
        ])
        ->and($result['budget_impact']['has_data'])->toBeTrue()
        ->and($result['budget_impact']['will_exceed'])->toBeFalse()
        ->and($result['budget_impact']['budgets'])->toHaveCount(1)
        ->and($result['budget_impact']['budgets'][0]['limit_amount'])->toBe(1_000_000)
        ->and($result['budget_impact']['budgets'][0]['spent_before'])->toBe(200_000)
        ->and($result['budget_impact']['budgets'][0]['remaining_before'])->toBe(800_000)
        ->and($result['budget_impact']['budgets'][0]['spent_after_estimate'])->toBe(300_000)
        ->and($result['budget_impact']['budgets'][0]['remaining_after_estimate'])->toBe(700_000)
        ->and($result['budget_impact']['budgets'][0]['percent_after_estimate'])->toBe(30)
        ->and($result['budget_impact']['budgets'][0]['status_after_estimate'])->toBe('healthy')
        ->and($result['risk_indicators'])->toBe([])
        ->and($result['data_quality']['limitations'])->toContain('Simulasi ini tidak membuat transaksi dan tidak mengubah saldo atau anggaran.');
});

it('menandai saldo tidak mencukupi tanpa menyamakan saldo dompet dengan total saldo', function () {
    $seed = spendingSimSeed($this->user);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 2_000_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
    ]);

    expect($result['assessment'])->toBe('insufficient_balance')
        ->and($result['balance_impact']['total_before'])->toBe(1_500_000)
        ->and($result['balance_impact']['total_after_estimate'])->toBe(-500_000)
        ->and($result['balance_impact']['total_covers_purchase'])->toBeFalse()
        ->and($result['balance_impact']['wallet']['before'])->toBe(1_300_000)
        ->and($result['balance_impact']['wallet']['after_estimate'])->toBe(-700_000)
        ->and($result['balance_impact']['wallet']['covers_purchase'])->toBeFalse()
        ->and($result['risk_indicators'])->toContainEqual([
            'key' => 'wallet_balance_shortfall',
            'level' => 'high',
            'message' => 'Saldo dompet Dompet Utama diperkirakan tidak cukup untuk pembelian ini.',
        ]);
});

it('menghitung dampak terhadap anggaran kategori yang tersedia', function () {
    $seed = spendingSimSeed($this->user);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 500_000,
        'category_id' => $seed['food']->id,
    ]);

    expect($result['assessment'])->toBe('within_budget')
        ->and($result['budget_impact']['budgets'][0]['spent_after_estimate'])->toBe(700_000)
        ->and($result['budget_impact']['budgets'][0]['remaining_after_estimate'])->toBe(300_000)
        ->and($result['budget_impact']['budgets'][0]['percent_after_estimate'])->toBe(70)
        ->and($result['budget_impact']['budgets'][0]['status_after_estimate'])->toBe('healthy');
});

it('menandai pembelian yang membuat anggaran terlampaui', function () {
    $seed = spendingSimSeed($this->user);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 900_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
    ]);

    expect($result['assessment'])->toBe('over_budget')
        ->and($result['budget_impact']['will_exceed'])->toBeTrue()
        ->and($result['budget_impact']['budgets'][0]['spent_after_estimate'])->toBe(1_100_000)
        ->and($result['budget_impact']['budgets'][0]['remaining_after_estimate'])->toBe(-100_000)
        ->and($result['budget_impact']['budgets'][0]['percent_after_estimate'])->toBe(110)
        ->and($result['budget_impact']['budgets'][0]['status_after_estimate'])->toBe('over')
        ->and($result['risk_indicators'])->toContainEqual([
            'key' => 'budget_will_exceed',
            'level' => 'high',
            'message' => 'Anggaran kategori Makan diperkirakan akan terlampaui.',
        ]);
});

it('menandai anggaran yang akan mendekati batas', function () {
    $seed = spendingSimSeed($this->user);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 600_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
    ]);

    expect($result['assessment'])->toBe('budget_warning')
        ->and($result['budget_impact']['will_exceed'])->toBeFalse()
        ->and($result['budget_impact']['budgets'][0]['spent_after_estimate'])->toBe(800_000)
        ->and($result['budget_impact']['budgets'][0]['percent_after_estimate'])->toBe(80)
        ->and($result['budget_impact']['budgets'][0]['status_after_estimate'])->toBe('warning');
});

it('tidak mengklaim dampak anggaran kategori jika kategori tidak dipilih', function () {
    $seed = spendingSimSeed($this->user);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'wallet_id' => $seed['main']->id,
    ]);

    expect($result['input']['category'])->toBeNull()
        ->and($result['assessment'])->toBe('insufficient_data')
        ->and($result['budget_impact']['has_data'])->toBeFalse()
        ->and($result['budget_impact']['budgets'])->toBe([])
        ->and($result['budget_impact']['reason'])->toBe('selection_incomplete_for_budget_scope')
        ->and($result['risk_indicators'])->toContainEqual([
            'key' => 'budget_not_assessed',
            'level' => 'unknown',
            'message' => 'Dampak anggaran belum dapat dinilai dari data yang tersedia.',
        ])
        ->and(json_encode($result))->not->toContain('Makan');
});

it('tidak mengklaim saldo dompet tertentu jika dompet tidak dipilih', function () {
    $seed = spendingSimSeed($this->user);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $seed['food']->id,
    ]);

    expect($result['input']['wallet'])->toBeNull()
        ->and($result['balance_impact']['wallet'])->toBeNull()
        ->and($result['balance_impact']['total_before'])->toBe(1_500_000)
        ->and($result['balance_impact']['total_after_estimate'])->toBe(1_400_000)
        ->and($result['assessment'])->toBe('within_budget')
        ->and($result['data_quality']['missing'])->toContain('wallet_not_selected')
        ->and(json_encode($result))->not->toContain('Dompet Utama');
});

it('menyatakan analisis anggaran tidak tersedia saat budget tidak ada', function () {
    $wallet = $this->user->wallets()->create([
        'name' => 'Dompet Utama', 'type' => 'cash', 'opening_balance' => 1_000_000,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $category = $this->user->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $category->id,
        'wallet_id' => $wallet->id,
    ]);

    expect($result['assessment'])->toBe('insufficient_data')
        ->and($result['budget_impact']['has_data'])->toBeFalse()
        ->and($result['budget_impact']['reason'])->toBe('no_budget_for_period')
        ->and($result['balance_impact']['total_covers_purchase'])->toBeTrue()
        ->and($result['data_quality']['missing'])->toContain('budget_not_available')
        ->and($result['summary'])->toContain('belum ada anggaran');
});

it('mengembalikan data tidak cukup untuk analisis anggaran ketika input belum lengkap', function () {
    $this->user->wallets()->create([
        'name' => 'Dompet Utama', 'type' => 'cash', 'opening_balance' => 1_000_000,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
    ]);

    expect($result['assessment'])->toBe('insufficient_data')
        ->and($result['budget_impact']['has_data'])->toBeFalse()
        ->and($result['input']['category'])->toBeNull()
        ->and($result['input']['wallet'])->toBeNull()
        ->and($result['data_quality']['missing'])->toContain('category_not_selected')
        ->and($result['data_quality']['missing'])->toContain('wallet_not_selected')
        ->and($result['data_quality']['missing'])->toContain('budget_not_available')
        ->and($result['data_quality']['limitations'])->toContain('Saldo saat ini bukan proyeksi seluruh kewajiban atau pendapatan masa depan.');
});

it('menolak kategori milik pengguna lain atau kategori pemasukan', function () {
    spendingSimSeed($this->user);
    $otherData = spendingSimOtherUserData($this->other);
    $incomeCategory = $this->user->categories()->create([
        'name' => 'Bonus', 'type' => 'income', 'icon_key' => 'salary',
    ]);

    expect(fn () => $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $otherData['category']->id,
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $incomeCategory->id,
    ]))->toThrow(FinancialToolException::class);
});

it('menolak dompet milik pengguna lain atau dompet tidak aktif', function () {
    spendingSimSeed($this->user);
    $otherData = spendingSimOtherUserData($this->other);
    $inactive = $this->user->wallets()->create([
        'name' => 'Dompet Lama', 'type' => 'cash', 'opening_balance' => 500_000,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => false,
    ]);

    expect(fn () => $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'wallet_id' => $otherData['wallet']->id,
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'wallet_id' => $inactive->id,
    ]))->toThrow(FinancialToolException::class);
});

it('menolak nominal yang tidak valid atau berada di luar batas aman', function () {
    $seed = spendingSimSeed($this->user);

    $invalidInputs = [
        ['category_id' => $seed['food']->id],
        ['amount' => 0],
        ['amount' => -100],
        ['amount' => 1000.5],
        ['amount' => '1000'],
        ['amount' => 9_000_000_000_001],
        ['amount' => 100_000, 'user_id' => $this->other->id],
    ];

    foreach ($invalidInputs as $input) {
        expect(fn () => $this->registry->execute($this->user, 'simulate_purchase_impact', $input))
            ->toThrow(FinancialToolException::class);
    }
});

it('mengisolasi data antar pengguna', function () {
    $seed = spendingSimSeed($this->user);
    $otherData = spendingSimOtherUserData($this->other);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
    ]);

    $encoded = json_encode($result);

    expect($result['balance_impact']['total_before'])->toBe(1_500_000)
        ->and($result['balance_impact']['total_before'])->not->toBe(9_999_000)
        ->and($encoded)->not->toContain('Dompet Lain')
        ->and($encoded)->not->toContain('Kategori Lain')
        ->and($encoded)->not->toContain('888888')
        ->and($otherData['wallet']->fresh()->opening_balance)->toBe(9_999_000);
});

it('tidak membuat atau mengubah transaksi saat simulasi', function () {
    $seed = spendingSimSeed($this->user);
    $before = Transaction::query()->orderBy('id')->get()->toArray();

    $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
    ]);

    expect(Transaction::query()->orderBy('id')->get()->toArray())->toBe($before)
        ->and($this->user->transactions()->count())->toBe(2);
});

it('tidak mengubah saldo pengguna saat simulasi', function () {
    $seed = spendingSimSeed($this->user);
    $balances = app(BalanceService::class);
    $before = $balances->totalForUser($this->user);

    $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
    ]);

    expect($balances->totalForUser($this->user))->toBe($before)
        ->and($balances->forWallet($seed['main']->fresh()))->toBe(1_300_000);
});

it('tidak mengubah budget pengguna saat simulasi', function () {
    $seed = spendingSimSeed($this->user);
    $budgetBefore = $seed['foodBudget']->fresh()->toArray();

    $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
    ]);

    expect($seed['foodBudget']->fresh()->toArray())->toBe($budgetBefore)
        ->and($this->user->budgets()->count())->toBe(1);
});

it('menggunakan bulan dari purchase_date untuk analisis anggaran', function () {
    $seed = spendingSimSeed($this->user);
    $this->user->budgets()->create([
        'category_id' => $seed['food']->id, 'year' => 2026, 'month' => 12, 'limit_amount' => 300_000,
    ]);
    $this->user->transactions()->create([
        'wallet_id' => $seed['main']->id, 'category_id' => $seed['food']->id, 'type' => 'expense',
        'amount' => 100_000, 'transaction_date' => '2026-12-03', 'notes' => 'Makan Desember',
    ]);

    $result = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 250_000,
        'category_id' => $seed['food']->id,
        'wallet_id' => $seed['main']->id,
        'purchase_date' => '2026-12-15',
    ]);

    expect($result['input']['purchase_date'])->toBe('2026-12-15')
        ->and($result['input']['purchase_month'])->toBe('2026-12')
        ->and($result['period']['from'])->toBe('2026-12-01')
        ->and($result['period']['to'])->toBe('2026-12-31')
        ->and($result['budget_impact']['period']['year'])->toBe(2026)
        ->and($result['budget_impact']['period']['month'])->toBe(12)
        ->and($result['budget_impact']['budgets'][0]['spent_before'])->toBe(100_000)
        ->and($result['budget_impact']['budgets'][0]['spent_after_estimate'])->toBe(350_000)
        ->and($result['assessment'])->toBe('over_budget')
        ->and($result['data_quality']['assumptions'])->toContain('balance_is_not_a_historical_snapshot_for_the_selected_purchase_date');
});

it('hanya menerapkan budget yang cocok dengan kategori dan dompet yang dipilih', function () {
    $seed = spendingSimSeed($this->user);
    $walletBudget = $this->user->budgets()->create([
        'wallet_id' => $seed['main']->id, 'year' => 2026, 'month' => 11, 'limit_amount' => 500_000,
    ]);
    $combined = $this->user->budgets()->create([
        'category_id' => $seed['food']->id, 'wallet_id' => $seed['cash']->id,
        'year' => 2026, 'month' => 11, 'limit_amount' => 100_000,
    ]);

    // Wallet budget applies when only the wallet is selected; category budget
    // and combined budget are not invented from a missing category.
    $walletOnly = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'wallet_id' => $seed['main']->id,
    ]);

    expect($walletOnly['budget_impact']['has_data'])->toBeTrue()
        ->and($walletOnly['budget_impact']['budgets'])->toHaveCount(1)
        ->and($walletOnly['budget_impact']['budgets'][0]['scope'])->toBe('wallet')
        ->and($walletOnly['budget_impact']['budgets'][0]['spent_before'])->toBe(200_000)
        ->and($walletOnly['budget_impact']['budgets'][0]['spent_after_estimate'])->toBe(300_000)
        ->and($walletOnly['budget_impact']['budgets'][0]['percent_after_estimate'])->toBe(60);

    // Combined budget for another wallet is not applied to the main wallet.
    expect($combined->fresh()->limit_amount)->toBe(100_000)
        ->and($walletBudget->fresh()->limit_amount)->toBe(500_000);

    // When only the category is selected, the combined wallet-scoped budget is
    // not assumed to apply.
    $categoryOnly = $this->registry->execute($this->user, 'simulate_purchase_impact', [
        'amount' => 100_000,
        'category_id' => $seed['food']->id,
    ]);

    expect($categoryOnly['budget_impact']['budgets'])->toHaveCount(1)
        ->and($categoryOnly['budget_impact']['budgets'][0]['scope'])->toBe('category')
        ->and($categoryOnly['budget_impact']['budgets'][0]['category'])->toBe('Makan');
});

it('menjalankan simulate_purchase_impact lewat orchestrator dan membangun simulation terstruktur', function () {
    $seed = spendingSimSeed($this->user);
    $conversation = spendingSimConversationFor($this->user);

    $requests = spendingSimFakeGemini([
        spendingSimFunctionCallResponse([[
            'name' => 'simulate_purchase_impact',
            'args' => [
                'amount' => 100_000,
                'category_id' => $seed['food']->id,
                'wallet_id' => $seed['main']->id,
                'description' => 'Sepatu',
            ],
            'id' => 'call-sim-1',
        ]]),
        spendingSimTextResponse('Dengan data yang tercatat, pembelian Rp100.000 masih dalam anggaran Makan.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Kalau aku beli sepatu Rp100.000, aman nggak?',
    ])->assertOk()
        ->assertJsonPath('data.assistant_message.content', 'Dengan data yang tercatat, pembelian Rp100.000 masih dalam anggaran Makan.');

    $functionResponses = spendingSimFunctionResponses($requests[1]);

    expect($requests)->toHaveCount(2)
        ->and($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['name'])->toBe('simulate_purchase_impact')
        ->and($functionResponses[0]['id'])->toBe('call-sim-1')
        ->and($functionResponses[0]['response']['result']['assessment'])->toBe('within_budget')
        ->and($functionResponses[0]['response']['result']['balance_impact']['total_after_estimate'])->toBe(1_400_000);

    $insight = $response->json('data.assistant_message.metadata.insight');

    expect($insight['type'])->toBe('purchase_simulation')
        ->and($insight['facts_origin'])->toBe('backend_financial_tools')
        ->and($insight['source_tools'])->toBe(['simulate_purchase_impact'])
        ->and($insight['period']['from'])->toBe('2026-11-01')
        ->and($insight['simulation']['simulation'])->toBeTrue()
        ->and($insight['simulation']['assessment'])->toBe('within_budget')
        ->and($insight['simulation']['input']['category'])->toBe('Makan')
        ->and($insight['simulation']['balance_impact']['total_before'])->toBe(1_500_000)
        ->and($insight['simulation']['budget_impact']['has_data'])->toBeTrue();

    $encoded = json_encode($insight);
    expect($encoded)->not->toContain('category_id')
        ->and($encoded)->not->toContain('wallet_id')
        ->and($encoded)->not->toContain('budget_id');

    // Historical chat remains compatible: no transaction is created by the simulation turn.
    expect($conversation->messages()->count())->toBe(2)
        ->and($this->user->transactions()->count())->toBe(2);
});

it('tidak mengubah data finansial ketika retry dengan client_message_id yang sama', function () {
    $seed = spendingSimSeed($this->user);
    $conversation = spendingSimConversationFor($this->user);

    $captured = spendingSimFakeGemini([
        spendingSimFunctionCallResponse([[
            'name' => 'simulate_purchase_impact',
            'args' => [
                'amount' => 100_000,
                'category_id' => $seed['food']->id,
                'wallet_id' => $seed['main']->id,
            ],
            'id' => 'call-sim-retry',
        ]]),
        spendingSimTextResponse('Simulasi siap.'),
    ]);

    $first = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Kalau beli Rp100.000 bagaimana?',
        'client_message_id' => 'sim-retry-001',
    ])->assertOk();

    $second = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Kalau beli Rp100.000 bagaimana?',
        'client_message_id' => 'sim-retry-001',
    ])->assertOk();

    expect($second->json('data.assistant_message.id'))->toBe($first->json('data.assistant_message.id'))
        ->and($second->json('data.assistant_message.metadata.insight.type'))->toBe('purchase_simulation')
        ->and($conversation->refresh()->messages()->count())->toBe(2)
        ->and($conversation->messages()->where('role', 'user')->count())->toBe(1)
        ->and($conversation->messages()->where('role', 'assistant')->count())->toBe(1)
        ->and($captured)->toHaveCount(2)
        ->and($this->user->transactions()->count())->toBe(2)
        ->and($this->user->budgets()->count())->toBe(1)
        ->and(DB::table('budgets')->where('id', $seed['foodBudget']->id)->value('limit_amount'))->toBe(1_000_000);
});
