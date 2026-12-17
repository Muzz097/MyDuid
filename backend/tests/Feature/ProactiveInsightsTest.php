<?php

use App\Exceptions\FinancialToolException;
use App\Models\User;
use App\Services\ProactiveInsightService;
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
    $this->wallet = $this->user->wallets()->create([
        'name' => 'Dompet Utama',
        'type' => 'cash',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
        'is_active' => true,
    ]);
    $this->food = $this->user->categories()->create(['name' => 'Makan', 'type' => 'expense', 'icon_key' => 'food']);
    $this->transport = $this->user->categories()->create(['name' => 'Transportasi', 'type' => 'expense', 'icon_key' => 'transport']);
    $this->salary = $this->user->categories()->create(['name' => 'Gaji', 'type' => 'income', 'icon_key' => 'salary']);
    $this->service = app(ProactiveInsightService::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

function piTx(User $user, int $walletId, int $categoryId, string $type, string $date, int $amount, ?string $notes = null): void
{
    $user->transactions()->create([
        'wallet_id' => $walletId,
        'category_id' => $categoryId,
        'type' => $type,
        'transaction_date' => $date,
        'amount' => $amount,
        'notes' => $notes,
    ]);
}

function piSeedSpendingIncrease(User $user, int $walletId, int $categoryId): void
{
    piTx($user, $walletId, $categoryId, 'expense', '2026-10-05', 100000);
    piTx($user, $walletId, $categoryId, 'expense', '2026-10-12', 100000);
    piTx($user, $walletId, $categoryId, 'expense', '2026-11-05', 150000);
    piTx($user, $walletId, $categoryId, 'expense', '2026-11-12', 150000);
}

function piSeedUnusualHistory(User $user, int $walletId, int $categoryId, bool $withCurrentLarge = true): void
{
    foreach (['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'] as $month) {
        piTx($user, $walletId, $categoryId, 'expense', $month.'-10', 100000, 'Pengeluaran rutin');
        piTx($user, $walletId, $categoryId, 'expense', $month.'-20', 100000, 'Pengeluaran rutin');
    }

    if ($withCurrentLarge) {
        piTx($user, $walletId, $categoryId, 'expense', '2026-11-10', 500000, 'Servis besar');
    }
}

function piGeminiUrl(): string
{
    return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-insight-test:generateContent';
}

/**
 * @param  list<array<string, mixed>>  $responses
 * @return ArrayObject<int, ClientRequest>
 */
function piFakeGemini(array $responses): ArrayObject
{
    $url = piGeminiUrl();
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
 * @param  list<array<string, mixed>>  $calls
 * @return array<string, mixed>
 */
function piFunctionCallResponse(array $calls): array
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
function piTextResponse(string $text): array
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
 * @return list<array<string, mixed>>
 */
function piFunctionResponses(ClientRequest $request): array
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

it('mendeteksi pengeluaran meningkat dibanding periode setara sebelumnya', function () {
    piSeedSpendingIncrease($this->user, $this->wallet->id, $this->food->id);

    $result = $this->service->forUser($this->user);
    $insight = collect($result['insights'])->firstWhere('type', 'spending_change');

    expect($result['insights'][0]['type'])->toBe('spending_change')
        ->and($insight)->not->toBeNull()
        ->and($insight['severity'])->toBe('attention')
        ->and($insight['priority'])->toBe(80)
        ->and($insight['title'])->toContain('naik 50%')
        ->and($insight['period'])->toBe([
            'key' => 'current_month',
            'label' => 'Bulan ini (November 2026)',
            'from' => '2026-11-01',
            'to' => '2026-11-20',
            'timezone' => 'Asia/Jakarta',
            'comparison' => [
                'basis' => 'same_days_previous_month',
                'from' => '2026-10-01',
                'to' => '2026-10-20',
            ],
        ]);

    $metrics = collect($insight['supporting_metrics'])->keyBy('key');
    expect($metrics['current_expense']['value'])->toBe(300000)
        ->and($metrics['current_expense']['currency'])->toBe('IDR')
        ->and($metrics['previous_expense']['value'])->toBe(200000)
        ->and($metrics['expense_delta']['value'])->toBe(100000)
        ->and($metrics['expense_change_percent']['value'])->toBe(50)
        ->and($metrics['current_transaction_count']['value'])->toBe(2)
        ->and($metrics['previous_transaction_count']['value'])->toBe(2)
        ->and($insight['calculation_basis'])->toContain('ReportService::summary')
        ->and($insight['source'])->toBe([
            'service' => 'ReportService::summary',
            'record_count' => 2,
        ])
        ->and($insight['evidence'][0]['current']['expense'])->toBe(300000)
        ->and($insight['evidence'][0]['previous']['expense'])->toBe(200000)
        ->and($insight['evidence'][0]['delta'])->toBe(100000);
});

it('mendeteksi pengeluaran menurun sebagai kemajuan positif tanpa menyimpulkan tabungan', function () {
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-10-05', 150000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-10-12', 150000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-05', 100000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-12', 100000);

    $result = $this->service->forUser($this->user);
    $insight = collect($result['insights'])->firstWhere('type', 'positive_progress');

    expect($result['insights'][0]['type'])->toBe('positive_progress')
        ->and($insight)->not->toBeNull()
        ->and($insight['severity'])->toBe('positive')
        ->and($insight['priority'])->toBe(60)
        ->and($insight['title'])->toContain('turun 33%')
        ->and($insight['description'])->toContain('hanya membandingkan pengeluaran')
        ->and($insight['description'])->not->toContain('tabungan');

    $metrics = collect($insight['supporting_metrics'])->keyBy('key');
    expect($metrics['current_expense']['value'])->toBe(200000)
        ->and($metrics['previous_expense']['value'])->toBe(300000)
        ->and($metrics['expense_delta']['value'])->toBe(-100000)
        ->and($metrics['expense_change_percent']['value'])->toBe(-33);
});

it('mendeteksi perubahan kategori dan memisahkan nominal dari frekuensi transaksi', function () {
    // Periode sebelumnya: 4 transaksi x Rp100.000.
    foreach (['2026-10-05', '2026-10-06', '2026-10-07', '2026-10-08'] as $date) {
        piTx($this->user, $this->wallet->id, $this->food->id, 'expense', $date, 100000);
    }

    // Periode berjalan: nominal naik, tetapi jumlah transaksi turun (2 x Rp300.000).
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-05', 300000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-12', 300000);

    $result = $this->service->forUser($this->user);
    $insight = collect($result['insights'])->firstWhere('type', 'category_change');

    expect($insight)->not->toBeNull()
        ->and($insight['severity'])->toBe('attention')
        ->and($insight['title'])->toContain('Makan naik 50%')
        ->and($insight['description'])->toContain('Jumlah transaksi berkurang dari 4 menjadi 2.');

    $metrics = collect($insight['supporting_metrics'])->keyBy('key');
    expect($metrics['current_amount']['value'])->toBe(600000)
        ->and($metrics['previous_amount']['value'])->toBe(400000)
        ->and($metrics['delta_amount']['value'])->toBe(200000)
        ->and($metrics['change_percent']['value'])->toBe(50)
        ->and($metrics['current_transaction_count']['value'])->toBe(2)
        ->and($metrics['previous_transaction_count']['value'])->toBe(4)
        ->and($insight['evidence'][0]['category'])->toBe('Makan')
        ->and($insight['evidence'][0]['transaction_count_delta'])->toBe(-2)
        ->and($insight['source']['service'])->toBe('ReportService::categoryChanges');
});

it('menghasilkan alert untuk anggaran yang mendekati batas', function () {
    $this->user->budgets()->create([
        'category_id' => $this->food->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 500000,
    ]);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-05', 200000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-08', 225000);

    $result = $this->service->forUser($this->user);
    $insight = collect($result['insights'])->firstWhere('type', 'budget_alert');

    expect($result['insights'])->toHaveCount(1)
        ->and($insight)->not->toBeNull()
        ->and($insight['title'])->toBe('1 anggaran mendekati batas')
        ->and($insight['severity'])->toBe('attention')
        ->and($insight['priority'])->toBe(90)
        ->and($insight['period']['from'])->toBe('2026-11-01')
        ->and($insight['period']['to'])->toBe('2026-11-30');

    $metrics = collect($insight['supporting_metrics'])->keyBy('key');
    expect($metrics['flagged_budget_count']['value'])->toBe(1)
        ->and($metrics['over_budget_count']['value'])->toBe(0)
        ->and($metrics['near_limit_budget_count']['value'])->toBe(1)
        ->and($metrics['highest_budget_usage_percent']['value'])->toBe(85)
        ->and($insight['evidence'][0])->toMatchArray([
            'kind' => 'budget',
            'scope' => 'category',
            'category' => 'Makan',
            'wallet' => null,
            'limit_amount' => 500000,
            'spent' => 425000,
            'remaining' => 75000,
            'percent' => 85,
            'status' => 'warning',
        ])
        ->and($insight['source']['service'])->toBe('BudgetProgressService::forBudgets');
});

it('menghasilkan alert untuk anggaran yang sudah terlampaui', function () {
    $this->user->budgets()->create([
        'category_id' => $this->food->id,
        'wallet_id' => $this->wallet->id,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 500000,
    ]);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-05', 300000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-10', 250000);

    $result = $this->service->forUser($this->user);
    $insight = collect($result['insights'])->firstWhere('type', 'budget_alert');

    expect($result['insights'])->toHaveCount(1)
        ->and($insight)->not->toBeNull()
        ->and($insight['title'])->toBe('1 anggaran sudah melewati batas')
        ->and($insight['severity'])->toBe('warning')
        ->and($insight['priority'])->toBe(100)
        ->and($insight['description'])->toContain('kelebihan Rp50.000');

    $metrics = collect($insight['supporting_metrics'])->keyBy('key');
    expect($metrics['flagged_budget_count']['value'])->toBe(1)
        ->and($metrics['over_budget_count']['value'])->toBe(1)
        ->and($metrics['near_limit_budget_count']['value'])->toBe(0)
        ->and($metrics['highest_budget_usage_percent']['value'])->toBe(110)
        ->and($insight['evidence'][0]['scope'])->toBe('category_wallet')
        ->and($insight['evidence'][0]['remaining'])->toBe(-50000)
        ->and($insight['evidence'][0]['status'])->toBe('over');
});

it('mendeteksi pengeluaran tidak biasa hanya dengan riwayat yang memadai', function () {
    piSeedUnusualHistory($this->user, $this->wallet->id, $this->food->id);

    $result = $this->service->forUser($this->user);
    $insight = collect($result['insights'])->firstWhere('type', 'unusual_spending');

    expect($result['insights'])->toHaveCount(1)
        ->and($insight)->not->toBeNull()
        ->and($insight['severity'])->toBe('attention')
        ->and($insight['priority'])->toBe(85)
        ->and($insight['title'])->toContain('Makan')
        ->and($insight['description'])->toContain('Rp500.000')
        ->and($insight['description'])->toContain('5 kali median')
        ->and($insight['description'])->toContain('10 November 2026')
        ->and($insight['period']['from'])->toBe('2026-11-01')
        ->and($insight['period']['to'])->toBe('2026-11-20');

    $metrics = collect($insight['supporting_metrics'])->keyBy('key');
    expect($metrics['transaction_amount']['value'])->toBe(500000)
        ->and($metrics['historical_median']['value'])->toBe(100000)
        ->and($metrics['historical_transaction_count']['value'])->toBe(12)
        ->and($metrics['ratio_to_median_percent']['value'])->toBe(500)
        ->and($insight['evidence'][0])->toMatchArray([
            'kind' => 'transaction',
            'transaction_date' => '2026-11-10',
            'amount' => 500000,
            'notes' => 'Servis besar',
            'category' => 'Makan',
            'historical_transaction_count' => 12,
            'historical_median' => 100000,
            'ratio_percent' => 500,
        ])
        ->and($insight['evidence'][0]['historical_period'])->toBe([
            'from' => '2026-05-01',
            'to' => '2026-10-31',
        ]);

    // Transaksi besar yang sama tidak dilaporkan ganda sebagai perubahan kategori.
    expect(collect($result['insights'])->firstWhere('type', 'category_change'))->toBeNull();
});

it('tidak menghasilkan insight pengeluaran tidak biasa saat data historis belum cukup', function () {
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-09-10', 100000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-09-20', 100000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-10-25', 100000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-10-28', 100000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-10', 1000000, 'Sekali besar');

    $result = $this->service->forUser($this->user);

    expect(collect($result['insights'])->firstWhere('type', 'unusual_spending'))->toBeNull()
        ->and($result['insights'])->toBe([]);
});

it('mengembalikan daftar insight kosong untuk pengguna tanpa transaksi', function () {
    $response = $this->actingAs($this->user)->getJson('/api/insights')->assertOk();

    expect($response->json('data.insights'))->toBe([])
        ->and($response->json('data.has_data'))->toBeFalse()
        ->and($response->json('data.limit'))->toBe(3)
        ->and($response->json('data.timezone'))->toBe('Asia/Jakarta')
        ->and($response->json('data.period'))->toBe([
            'key' => 'current_month',
            'label' => 'Bulan ini (November 2026)',
            'from' => '2026-11-01',
            'to' => '2026-11-20',
            'timezone' => 'Asia/Jakarta',
        ]);
});

it('tidak membuat insight anggaran untuk pengguna tanpa anggaran', function () {
    piSeedSpendingIncrease($this->user, $this->wallet->id, $this->food->id);

    expect($this->user->budgets()->count())->toBe(0);

    $result = $this->service->forUser($this->user);
    $types = array_column($result['insights'], 'type');

    expect($types)->toContain('spending_change')
        ->and($types)->not->toContain('budget_alert');
});

it('mengisolasi data insight antar pengguna dan mengabaikan user_id dari klien', function () {
    $other = User::factory()->create();
    $otherWallet = $other->wallets()->create([
        'name' => 'Dompet Lain',
        'type' => 'cash',
        'opening_balance' => 0,
        'icon_type' => 'preset',
        'icon_key' => 'cash',
        'is_active' => true,
    ]);
    $otherCategory = $other->categories()->create(['name' => 'Rahasia Lain', 'type' => 'expense', 'icon_key' => 'other']);
    piTx($other, $otherWallet->id, $otherCategory->id, 'expense', '2026-11-05', 9876543, 'Data pengguna lain');
    $other->budgets()->create([
        'category_id' => $otherCategory->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 5555555,
    ]);

    piSeedSpendingIncrease($this->user, $this->wallet->id, $this->food->id);

    // Pastikan data pengguna lain memang menghasilkan insight untuk dirinya sendiri.
    $otherResponse = $this->actingAs($other)->getJson('/api/insights')->assertOk();
    expect(array_column($otherResponse->json('data.insights'), 'type'))->toContain('budget_alert');

    $response = $this->actingAs($this->user)
        ->getJson('/api/insights?user_id='.$other->id)
        ->assertOk();

    $encoded = json_encode($response->json('data.insights'));

    $types = array_column($response->json('data.insights'), 'type');
    expect($types)->toContain('spending_change')
        ->and($types)->not->toContain('budget_alert')
        ->and($encoded)->not->toContain('Rahasia Lain')
        ->and($encoded)->not->toContain('9876543')
        ->and($encoded)->not->toContain('5555555')
        ->and($encoded)->toContain('300000')
        ->and($encoded)->toContain('200000');
});

it('memakai periode bulan berjalan sampai hari ini dan zona Asia/Jakarta', function () {
    $response = $this->actingAs($this->user)->getJson('/api/insights')->assertOk();

    expect($response->json('data.generated_at'))->toBe('2026-11-20T10:00:00+07:00')
        ->and($response->json('data.timezone'))->toBe('Asia/Jakarta')
        ->and($response->json('data.period.from'))->toBe('2026-11-01')
        ->and($response->json('data.period.to'))->toBe('2026-11-20')
        ->and($response->json('data.comparison'))->toBe([
            'basis' => 'same_days_previous_month',
            'from' => '2026-10-01',
            'to' => '2026-10-20',
        ]);
});

it('mengikuti batas hari Asia/Jakarta saat pergantian bulan', function () {
    Carbon::setTestNow(Carbon::create(2026, 11, 1, 0, 30, 0, 'Asia/Jakarta'));

    $response = $this->actingAs($this->user)->getJson('/api/insights')->assertOk();

    expect($response->json('data.generated_at'))->toBe('2026-11-01T00:30:00+07:00')
        ->and($response->json('data.period.from'))->toBe('2026-11-01')
        ->and($response->json('data.period.to'))->toBe('2026-11-01')
        ->and($response->json('data.comparison'))->toBe([
            'basis' => 'same_days_previous_month',
            'from' => '2026-10-01',
            'to' => '2026-10-01',
        ]);
});

it('tidak menghasilkan insight duplikat dan membatasi hasil maksimal tiga', function () {
    // Riwayat Makan: 12 transaksi pada 6 bulan dengan median Rp100.000.
    piSeedUnusualHistory($this->user, $this->wallet->id, $this->food->id, withCurrentLarge: false);

    // Periode sebelumnya Transportasi: 4 x Rp100.000.
    foreach (['2026-10-02', '2026-10-04', '2026-10-06', '2026-10-08'] as $date) {
        piTx($this->user, $this->wallet->id, $this->transport->id, 'expense', $date, 100000);
    }

    // Bulan berjalan: Makan Rp700.000 (3 transaksi, termasuk satu tidak biasa),
    // Transportasi Rp600.000 (2 transaksi).
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-05', 500000, 'Servis besar');
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-07', 100000);
    piTx($this->user, $this->wallet->id, $this->food->id, 'expense', '2026-11-08', 100000);
    piTx($this->user, $this->wallet->id, $this->transport->id, 'expense', '2026-11-06', 300000);
    piTx($this->user, $this->wallet->id, $this->transport->id, 'expense', '2026-11-12', 300000);

    $this->user->budgets()->create([
        'category_id' => $this->food->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 300000,
    ]);

    $result = $this->service->forUser($this->user);
    $types = array_column($result['insights'], 'type');
    $ids = array_column($result['insights'], 'id');
    $priorities = array_column($result['insights'], 'priority');

    expect($result['insights'])->toHaveCount(3)
        ->and($types)->toBe(['budget_alert', 'unusual_spending', 'spending_change'])
        ->and(array_unique($ids))->toHaveCount(3)
        ->and($priorities)->toBe([100, 85, 80])
        ->and(collect($result['insights'])->where('type', 'category_change'))->toBeEmpty();

    $second = $this->service->forUser($this->user);
    expect(array_column($second['insights'], 'id'))->toBe($ids);
});

it('mengembalikan angka backend tanpa memanggil Gemini dan tanpa mutasi data', function () {
    piSeedSpendingIncrease($this->user, $this->wallet->id, $this->food->id);
    $this->user->budgets()->create([
        'category_id' => $this->food->id,
        'wallet_id' => null,
        'year' => 2026,
        'month' => 11,
        'limit_amount' => 250000,
    ]);

    $tables = ['transactions', 'budgets', 'wallets', 'categories', 'transfers', 'ai_conversations', 'ai_messages'];
    $before = [];
    foreach ($tables as $table) {
        $before[$table] = DB::table($table)->count();
    }

    Http::fake();

    $response = $this->actingAs($this->user)->getJson('/api/insights')->assertOk();

    Http::assertNothingSent();

    foreach ($tables as $table) {
        expect(DB::table($table)->count())->toBe($before[$table]);
    }

    // Data aktual: pengeluaran Rp300.000 vs Rp200.000, anggaran Rp300.000 dari batas Rp250.000.
    $insights = collect($response->json('data.insights'));
    $spending = $insights->firstWhere('type', 'spending_change');
    $expenseMetric = collect($spending['supporting_metrics'])->firstWhere('key', 'current_expense');

    expect($expenseMetric['value'])->toBe(300000)
        ->and($spending['evidence'][0]['previous']['expense'])->toBe(200000);

    $budget = $insights->firstWhere('type', 'budget_alert');
    expect($budget['evidence'][0]['spent'])->toBe(300000)
        ->and($budget['evidence'][0]['limit_amount'])->toBe(250000)
        ->and($budget['evidence'][0]['remaining'])->toBe(-50000);
});

it('memerlukan autentikasi untuk endpoint insight', function () {
    $this->getJson('/api/insights')->assertUnauthorized();
});

it('mendaftarkan tool insight proaktif dan mempertahankan semua financial tools lama', function () {
    $registry = app(FinancialToolRegistry::class);

    expect($registry->names())->toBe([
        'get_financial_summary',
        'get_category_breakdown',
        'get_wallet_activity',
        'get_largest_expense',
        'get_recent_transactions',
        'get_spending_trends',
        'get_financial_insights',
        'simulate_purchase_impact',
    ]);

    $definition = collect($registry->definitions())->firstWhere('name', 'get_financial_insights');
    expect($definition['parameters']['type'])->toBe('object')
        ->and($definition['parameters']['additionalProperties'])->toBeFalse();

    // Data cukup untuk seluruh tool lama dan tool insight.
    piTx($this->user, $this->wallet->id, $this->salary->id, 'income', '2026-10-01', 4000000);
    piSeedSpendingIncrease($this->user, $this->wallet->id, $this->food->id);

    $summary = $registry->execute($this->user, 'get_financial_summary', ['period' => 'current_month']);
    $categories = $registry->execute($this->user, 'get_category_breakdown', ['period' => 'current_month']);
    $wallets = $registry->execute($this->user, 'get_wallet_activity', ['period' => 'current_month']);
    $largest = $registry->execute($this->user, 'get_largest_expense', ['period' => 'current_month']);
    $recent = $registry->execute($this->user, 'get_recent_transactions', ['period' => 'current_month', 'limit' => 5]);
    $trends = $registry->execute($this->user, 'get_spending_trends', ['months' => 3]);
    $insights = $registry->execute($this->user, 'get_financial_insights', []);

    expect($summary['expense'])->toBe(300000)
        ->and($summary['transaction_count'])->toBe(2)
        ->and($categories['top_by_amount']['name'])->toBe('Makan')
        ->and($wallets['has_data'])->toBeTrue()
        ->and($largest['largest_expense']['amount'])->toBe(150000)
        ->and($recent['has_data'])->toBeTrue()
        ->and($trends['has_data'])->toBeTrue()
        ->and($insights['timezone'])->toBe('Asia/Jakarta')
        ->and(array_column($insights['insights'], 'type'))->toContain('spending_change');

    expect(fn () => $registry->execute($this->user, 'get_financial_insights', ['user_id' => 99]))
        ->toThrow(FinancialToolException::class);
});

it('mengintegrasikan insight proaktif ke chat i-AI tanpa angka karangan', function () {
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

    piSeedSpendingIncrease($this->user, $this->wallet->id, $this->food->id);
    $conversation = $this->user->aiConversations()->create(['title' => 'Insight keuangan']);

    $requests = piFakeGemini([
        piFunctionCallResponse([
            ['name' => 'get_financial_insights', 'args' => [], 'id' => 'call-insight'],
        ]),
        piTextResponse('Menurutku pengeluaranmu sekitar Rp9.999.999 bulan ini.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Apa yang perlu saya perhatikan bulan ini?',
    ])->assertOk();

    $declarations = array_column($requests[0]->data()['tools'][0]['functionDeclarations'], 'name');
    expect($declarations)->toContain('get_financial_insights')
        ->and($declarations)->toContain('create_transaction_draft')
        ->and($declarations)->toContain('create_budget_draft')
        ->and($declarations)->toContain('update_budget_draft')
        ->and($declarations)->toContain('create_wallet_goal_draft')
        ->and($declarations)->toContain('update_wallet_goal_draft')
        ->and($declarations)->toHaveCount(13);

    $functionResponses = piFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['name'])->toBe('get_financial_insights')
        ->and($functionResponses[0]['id'])->toBe('call-insight')
        ->and($functionResponses[0]['response']['result']['timezone'])->toBe('Asia/Jakarta')
        ->and($functionResponses[0]['response']['result']['insights'])->not->toBeEmpty();

    $insight = $response->json('data.assistant_message.metadata.insight');

    expect($insight['type'])->toBe('proactive_insights')
        ->and($insight['facts_origin'])->toBe('backend_financial_tools')
        ->and($insight['source_tools'])->toBe(['get_financial_insights'])
        ->and($insight['period']['from'])->toBe('2026-11-01')
        ->and($insight['period']['to'])->toBe('2026-11-20')
        ->and($insight['proactive_insights'])->not->toBeEmpty();

    $spending = collect($insight['proactive_insights'])->firstWhere('type', 'spending_change');
    $metric = collect($spending['supporting_metrics'])->firstWhere('key', 'current_expense');

    expect($metric['value'])->toBe(300000)
        ->and($spending['description'])->toContain('Rp300.000')
        ->and($spending['calculation_basis'])->toContain('ReportService::summary');

    $encoded = json_encode($insight['proactive_insights']);
    expect($encoded)->not->toContain('9999999')
        ->and($encoded)->not->toContain('transaction_id')
        ->and($encoded)->not->toContain('category_id')
        ->and($encoded)->not->toContain('wallet_id');

    $stored = $conversation->refresh()->messages()->where('role', 'assistant')->firstOrFail();
    expect($stored->metadata['insight']['type'] ?? null)->toBe('proactive_insights')
        ->and($stored->metadata['insight']['proactive_insights'][0]['type'] ?? null)->toBe('spending_change');
});

it('menyimpan insight proaktif kosong dengan aman saat belum ada data', function () {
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

    $conversation = $this->user->aiConversations()->create(['title' => 'Tanpa data']);

    $requests = piFakeGemini([
        piFunctionCallResponse([
            ['name' => 'get_financial_insights', 'args' => [], 'id' => 'call-empty'],
        ]),
        piTextResponse('Belum ada insight yang cukup kuat untuk ditampilkan.'),
    ]);

    $response = $this->actingAs($this->user)->postJson("/api/ai/conversations/{$conversation->id}/chat", [
        'content' => 'Ada insight apa?',
    ])->assertOk();

    $functionResponses = piFunctionResponses($requests[1]);
    expect($functionResponses[0]['response']['result']['has_data'])->toBeFalse()
        ->and($functionResponses[0]['response']['result']['insights'])->toBe([]);

    $insight = $response->json('data.assistant_message.metadata.insight');
    expect($insight['type'])->toBe('proactive_insights')
        ->and($insight['has_data'])->toBeFalse()
        ->and($insight['interpretation'])->toBe('Belum ada insight yang cukup kuat untuk ditampilkan.');
});
