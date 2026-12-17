<?php

use App\Exceptions\FinancialToolException;
use App\Exceptions\UnknownFinancialToolException;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\ReportService;
use App\Support\Ai\FinancialTools\FinancialToolRegistry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 20, 10, 0, 0, 'Asia/Jakarta'));
    $this->registry = app(FinancialToolRegistry::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * @return array<string, mixed>
 */
function financialToolSeed(User $user): array
{
    $bca = $user->wallets()->create([
        'name' => 'BCA', 'type' => 'bank', 'opening_balance' => 1000000,
        'icon_type' => 'preset', 'icon_key' => 'bank', 'is_active' => true,
    ]);
    $cash = $user->wallets()->create([
        'name' => 'Tunai', 'type' => 'cash', 'opening_balance' => 200000,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);

    $food = $user->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);
    $transport = $user->categories()->create(['name' => 'Transportasi', 'type' => 'expense', 'icon_key' => 'transport']);
    $salary = $user->categories()->create(['name' => 'Gaji', 'type' => 'income', 'icon_key' => 'salary']);

    // Previous month: October 2026.
    $user->transactions()->create([
        'wallet_id' => $bca->id, 'category_id' => $salary->id, 'type' => 'income',
        'amount' => 4000000, 'transaction_date' => '2026-10-01', 'notes' => 'Gaji Oktober',
    ]);
    $user->transactions()->create([
        'wallet_id' => $bca->id, 'category_id' => $food->id, 'type' => 'expense',
        'amount' => 100000, 'transaction_date' => '2026-10-10', 'notes' => 'Makan Oktober',
    ]);

    // Current month: November 2026.
    $user->transactions()->create([
        'wallet_id' => $bca->id, 'category_id' => $salary->id, 'type' => 'income',
        'amount' => 5000000, 'transaction_date' => '2026-11-01', 'notes' => 'Gaji November',
    ]);
    $makan = $user->transactions()->create([
        'wallet_id' => $bca->id, 'category_id' => $food->id, 'type' => 'expense',
        'amount' => 150000, 'transaction_date' => '2026-11-05', 'notes' => 'Makan Siang',
    ]);
    $user->transactions()->create([
        'wallet_id' => $cash->id, 'category_id' => $transport->id, 'type' => 'expense',
        'amount' => 50000, 'transaction_date' => '2026-11-05', 'notes' => 'Ojek',
    ]);
    $user->transactions()->create([
        'wallet_id' => $cash->id, 'category_id' => $transport->id, 'type' => 'expense',
        'amount' => 30000, 'transaction_date' => '2026-11-06', 'notes' => 'Parkir',
    ]);
    $split = $user->transactions()->create([
        'wallet_id' => $bca->id, 'category_id' => $food->id, 'type' => 'expense',
        'amount' => 100000, 'transaction_date' => '2026-11-07', 'notes' => 'Belanja campur',
    ]);
    $split->allocations()->createMany([
        ['user_id' => $user->id, 'category_id' => $food->id, 'amount' => 60000, 'description' => 'Makan'],
        ['user_id' => $user->id, 'category_id' => $transport->id, 'amount' => 40000, 'description' => 'Transport'],
    ]);

    // Soft-deleted transaction must be ignored.
    $deleted = $user->transactions()->create([
        'wallet_id' => $bca->id, 'category_id' => $food->id, 'type' => 'expense',
        'amount' => 999000, 'transaction_date' => '2026-11-09', 'notes' => 'Dihapus',
    ]);
    $deleted->delete();

    // Transfer is not income or expense.
    $user->transfers()->create([
        'source_wallet_id' => $bca->id, 'destination_wallet_id' => $cash->id,
        'amount' => 300000, 'transfer_date' => '2026-11-04', 'notes' => 'Tarik tunai',
    ]);

    return compact('bca', 'cash', 'food', 'transport', 'salary', 'makan', 'split');
}

function financialToolOtherUserData(User $other): void
{
    $wallet = $other->wallets()->create([
        'name' => 'Dompet Lain', 'type' => 'cash', 'opening_balance' => 0,
        'icon_type' => 'preset', 'icon_key' => 'cash', 'is_active' => true,
    ]);
    $category = $other->categories()->create(['name' => 'Lain', 'type' => 'expense', 'icon_key' => 'other']);
    $other->transactions()->create([
        'wallet_id' => $wallet->id, 'category_id' => $category->id, 'type' => 'expense',
        'amount' => 888888, 'transaction_date' => '2026-11-05', 'notes' => 'Data pengguna lain',
    ]);
}

it('mendefinisikan delapan tool read-only dengan skema yang menolak properti tambahan', function () {
    $definitions = $this->registry->definitions();

    expect($this->registry->names())->toBe([
        'get_financial_summary',
        'get_category_breakdown',
        'get_wallet_activity',
        'get_largest_expense',
        'get_recent_transactions',
        'get_spending_trends',
        'get_financial_insights',
        'simulate_purchase_impact',
    ])->and($definitions)->toHaveCount(8);

    foreach ($definitions as $definition) {
        expect($definition['name'])->toBeString()
            ->and($definition['description'])->toBeString()
            ->and($definition['parameters']['type'])->toBe('object')
            ->and($definition['parameters']['additionalProperties'])->toBeFalse();
    }

    $periodTools = collect($definitions)->whereIn('name', [
        'get_financial_summary',
        'get_category_breakdown',
        'get_wallet_activity',
        'get_largest_expense',
        'get_recent_transactions',
    ]);

    foreach ($periodTools as $definition) {
        expect($definition['parameters']['properties'])->toHaveKey('period');
    }

    $trends = collect($definitions)->firstWhere('name', 'get_spending_trends');
    expect($trends['parameters']['properties'])->toHaveKey('months')
        ->and($trends['parameters']['properties']['months']['minimum'])->toBe(3)
        ->and($trends['parameters']['properties']['months']['maximum'])->toBe(12)
        ->and($trends['parameters']['properties']['months']['default'])->toBe(6);
});

it('mengembalikan ringkasan bulan berjalan dan bulan lalu dengan periode eksplisit', function () {
    $user = User::factory()->create();
    financialToolSeed($user);

    $current = $this->registry->execute($user, 'get_financial_summary', ['period' => 'current_month']);
    $previous = $this->registry->execute($user, 'get_financial_summary', ['period' => 'previous_month']);

    expect($current['period'])->toBe([
        'key' => 'current_month',
        'label' => 'Bulan ini (November 2026)',
        'from' => '2026-11-01',
        'to' => '2026-11-30',
    ])->and($current['income'])->toBe(5000000)
        ->and($current['expense'])->toBe(330000)
        ->and($current['net'])->toBe(4670000)
        ->and($current['transaction_count'])->toBe(5)
        ->and($current['has_data'])->toBeTrue()
        ->and($current['comparison_basis'])->toBe('previous_month')
        ->and($current['previous']['from'])->toBe('2026-10-01')
        ->and($current['previous']['to'])->toBe('2026-10-31')
        ->and($current['previous']['income'])->toBe(4000000)
        ->and($current['previous']['expense'])->toBe(100000)
        ->and($current['previous']['expense_change_percent'])->toBe(230);

    expect($previous['period'])->toBe([
        'key' => 'previous_month',
        'label' => 'Bulan lalu (Oktober 2026)',
        'from' => '2026-10-01',
        'to' => '2026-10-31',
    ])->and($previous['income'])->toBe(4000000)
        ->and($previous['expense'])->toBe(100000)
        ->and($previous['transaction_count'])->toBe(2);
});

it('menghitung breakdown kategori split allocation tanpa double counting', function () {
    $user = User::factory()->create();
    financialToolSeed($user);

    $byAmount = $this->registry->execute($user, 'get_category_breakdown', [
        'period' => 'current_month', 'type' => 'expense', 'sort_by' => 'amount',
    ]);
    $byCount = $this->registry->execute($user, 'get_category_breakdown', [
        'period' => 'current_month', 'type' => 'expense', 'sort_by' => 'count',
    ]);

    expect($byAmount['period']['from'])->toBe('2026-11-01')
        ->and($byAmount['type'])->toBe('expense')
        ->and($byAmount['has_data'])->toBeTrue()
        ->and($byAmount['categories'])->toHaveCount(2)
        ->and($byAmount['top_by_amount']['name'])->toBe('Makan')
        ->and($byAmount['top_by_amount']['amount'])->toBe(210000)
        ->and($byAmount['top_by_amount']['count'])->toBe(2)
        ->and($byAmount['top_by_amount']['average'])->toBe(105000)
        ->and($byAmount['top_by_amount']['share_percent'])->toBe(63)
        ->and($byAmount['top_by_count']['name'])->toBe('Transportasi')
        ->and($byAmount['top_by_count']['amount'])->toBe(120000)
        ->and($byAmount['top_by_count']['count'])->toBe(3)
        ->and(array_sum(array_column($byAmount['categories'], 'amount')))->toBe(330000);

    expect($byCount['sort_by'])->toBe('count')
        ->and($byCount['categories'][0]['name'])->toBe('Transportasi')
        ->and($byCount['categories'][0]['count'])->toBe(3);
});

it('matches report category totals without querying the comparison period for AI', function () {
    $user = User::factory()->create();
    financialToolSeed($user);
    financialToolOtherUserData(User::factory()->create());

    $reports = app(ReportService::class);
    $legacy = $reports->categories(
        $user,
        Carbon::parse('2026-11-01', 'Asia/Jakarta'),
        Carbon::parse('2026-11-30', 'Asia/Jakarta'),
        'expense',
    );
    $fields = ['category_id', 'name', 'amount', 'count', 'average', 'share_percent'];
    $expectedByAmount = array_map(
        fn (array $row) => array_intersect_key($row, array_flip($fields)),
        $legacy['by_amount'],
    );
    $expectedByCount = array_map(
        fn (array $row) => array_intersect_key($row, array_flip($fields)),
        $legacy['by_count'],
    );

    $connection = DB::connection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    try {
        $result = $this->registry->execute($user, 'get_category_breakdown', [
            'period' => 'custom',
            'from' => '2026-11-01',
            'to' => '2026-11-30',
            'type' => 'expense',
        ]);
        $queryCount = count($connection->getQueryLog());
    } finally {
        $connection->disableQueryLog();
    }

    expect($result['categories'])->toBe($expectedByAmount)
        ->and($result['top_by_count'])->toBe($expectedByCount[0])
        ->and($result['top_by_amount'])->toBe($expectedByAmount[0])
        ->and($queryCount)->toBe(2)
        ->and(array_column($result['categories'], 'name'))->not->toContain('Lain');
});

it('mengembalikan aktivitas dompet dengan saldo otoritatif dan transfer terpisah', function () {
    $user = User::factory()->create();
    $seed = financialToolSeed($user);

    $result = $this->registry->execute($user, 'get_wallet_activity', ['period' => 'current_month']);
    $wallets = collect($result['wallets'])->keyBy('wallet_id');

    $expectedBalance = app(BalanceService::class)->forWallet($seed['bca']);

    expect($result['period']['from'])->toBe('2026-11-01')
        ->and($result['has_data'])->toBeTrue()
        ->and($result['total_current_balance'])->toBe(9770000)
        ->and($wallets[$seed['bca']->id]['balance'])->toBe($expectedBalance)
        ->and($wallets[$seed['bca']->id]['balance'])->toBe(9350000)
        ->and($wallets[$seed['bca']->id]['income'])->toBe(5000000)
        ->and($wallets[$seed['bca']->id]['expense'])->toBe(250000)
        ->and($wallets[$seed['bca']->id]['transfer_out'])->toBe(300000)
        ->and($wallets[$seed['bca']->id]['transfer_in'])->toBe(0)
        ->and($wallets[$seed['bca']->id]['transaction_count'])->toBe(3)
        ->and($wallets[$seed['cash']->id]['income'])->toBe(0)
        ->and($wallets[$seed['cash']->id]['expense'])->toBe(80000)
        ->and($wallets[$seed['cash']->id]['transfer_in'])->toBe(300000)
        ->and($wallets[$seed['cash']->id]['balance'])->toBe(420000);
});

it('mengembalikan pengeluaran terbesar tanpa soft deleted dan tanpa data pengguna lain', function () {
    $user = User::factory()->create();
    $seed = financialToolSeed($user);
    financialToolOtherUserData(User::factory()->create());

    $result = $this->registry->execute($user, 'get_largest_expense', ['period' => 'current_month']);

    expect($result['has_expense'])->toBeTrue()
        ->and($result['largest_expense']['transaction_id'])->toBe($seed['makan']->id)
        ->and($result['largest_expense']['amount'])->toBe(150000)
        ->and($result['largest_expense']['date'])->toBe('2026-11-05')
        ->and($result['largest_expense']['notes'])->toBe('Makan Siang')
        ->and($result['largest_expense']['category']['name'])->toBe('Makan')
        ->and($result['largest_expense']['wallet']['name'])->toBe('BCA');
});

it('mengembalikan transaksi terbaru sesuai limit, urutan, dan tanpa transfer', function () {
    $user = User::factory()->create();
    financialToolSeed($user);

    $result = $this->registry->execute($user, 'get_recent_transactions', [
        'period' => 'current_month', 'limit' => 3,
    ]);

    expect($result['limit'])->toBe(3)
        ->and($result['has_data'])->toBeTrue()
        ->and($result['transactions'])->toHaveCount(3)
        ->and(array_column($result['transactions'], 'notes'))->toBe(['Belanja campur', 'Parkir', 'Ojek'])
        ->and(array_column($result['transactions'], 'type'))->each->toBe('expense')
        ->and($result['transactions'][0]['amount'])->toBe(100000)
        ->and($result['transactions'][0]['category']['name'])->toBe('Makan')
        ->and($result['transactions'][0]['wallet']['name'])->toBe('BCA');
});

it('meresolusi periode custom yang valid dan menolak periode custom yang tidak valid', function () {
    $user = User::factory()->create();
    financialToolSeed($user);

    $summary = $this->registry->execute($user, 'get_financial_summary', [
        'period' => 'custom', 'from' => '2026-11-05', 'to' => '2026-11-06',
    ]);

    expect($summary['period'])->toBe([
        'key' => 'custom', 'label' => 'Rentang khusus', 'from' => '2026-11-05', 'to' => '2026-11-06',
    ])->and($summary['expense'])->toBe(230000)
        ->and($summary['transaction_count'])->toBe(3);

    expect(fn () => $this->registry->execute($user, 'get_financial_summary', [
        'period' => 'custom', 'from' => '2026-11-10', 'to' => '2026-11-01',
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $this->registry->execute($user, 'get_financial_summary', [
        'period' => 'custom', 'from' => '2025-01-01', 'to' => '2026-06-01',
    ]))->toThrow(FinancialToolException::class);
});

it('menolak parameter tidak dikenal, tipe salah, dan limit di atas sepuluh', function () {
    $user = User::factory()->create();

    expect(fn () => $this->registry->execute($user, 'get_financial_summary', [
        'period' => 'current_month', 'user_id' => 99,
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $this->registry->execute($user, 'get_financial_summary', [
        'period' => ['current_month'],
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $this->registry->execute($user, 'get_financial_summary', [
        'period' => 'unknown_period',
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $this->registry->execute($user, 'get_category_breakdown', [
        'period' => 'current_month', 'type' => 'transfer',
    ]))->toThrow(FinancialToolException::class);

    expect(fn () => $this->registry->execute($user, 'get_recent_transactions', [
        'period' => 'current_month', 'limit' => 11,
    ]))->toThrow(FinancialToolException::class);
});

it('mengembalikan hasil kosong eksplisit ketika periode tidak memiliki transaksi', function () {
    $user = User::factory()->create();
    financialToolSeed($user);

    $input = ['period' => 'custom', 'from' => '2020-01-01', 'to' => '2020-01-31'];

    $summary = $this->registry->execute($user, 'get_financial_summary', $input);
    $categories = $this->registry->execute($user, 'get_category_breakdown', $input);
    $wallets = $this->registry->execute($user, 'get_wallet_activity', $input);
    $largest = $this->registry->execute($user, 'get_largest_expense', $input);
    $recent = $this->registry->execute($user, 'get_recent_transactions', $input);

    expect($summary['has_data'])->toBeFalse()
        ->and($summary['income'])->toBe(0)
        ->and($summary['expense'])->toBe(0)
        ->and($summary['transaction_count'])->toBe(0)
        ->and($categories['has_data'])->toBeFalse()
        ->and($categories['categories'])->toBe([])
        ->and($categories['top_by_amount'])->toBeNull()
        ->and($wallets['has_data'])->toBeTrue() // dompet tetap ada, aktivitas periode nol
        ->and($wallets['wallets'][0]['income'])->toBe(0)
        ->and($wallets['wallets'][0]['expense'])->toBe(0)
        ->and($largest['has_expense'])->toBeFalse()
        ->and($largest['largest_expense'])->toBeNull()
        ->and($recent['has_data'])->toBeFalse()
        ->and($recent['transactions'])->toBe([]);
});

it('menolak tool yang tidak ada atau di luar whitelist dengan aman', function () {
    $user = User::factory()->create();

    expect(fn () => $this->registry->execute($user, 'delete_all_transactions', ['period' => 'current_month']))
        ->toThrow(UnknownFinancialToolException::class);

    expect(fn () => $this->registry->execute($user, 'raw_sql', ['query' => 'select * from users']))
        ->toThrow(UnknownFinancialToolException::class);

    expect($this->registry->has('get_financial_summary'))->toBeTrue()
        ->and($this->registry->has('raw_sql'))->toBeFalse();
});
