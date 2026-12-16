<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only proactive financial insight engine.
 *
 * All monetary values are integer whole Rupiah and all periods use
 * Asia/Jakarta day boundaries. The engine never writes financial data and
 * never calls an AI provider; it only derives deterministic, evidence-backed
 * insights from the authenticated user's own records.
 *
 * Authoritative calculations are reused from ReportService (summary and
 * category changes) and BudgetProgressService (budget spending). Unusual
 * spending uses a narrow read-only historical baseline query because no
 * existing service exposes per-transaction historical medians.
 */
class ProactiveInsightService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const MAX_INSIGHTS = 3;

    private const SPENDING_CHANGE_MIN_PERCENT = 20;

    private const SPENDING_CHANGE_MIN_DELTA = 50000;

    private const MIN_EXPENSE_TRANSACTIONS_PER_PERIOD = 2;

    private const CATEGORY_CHANGE_MIN_PERCENT = 25;

    private const CATEGORY_CHANGE_MIN_DELTA = 50000;

    private const MAX_CATEGORY_CHANGE_INSIGHTS = 2;

    private const UNUSUAL_HISTORY_MONTHS = 6;

    private const UNUSUAL_MIN_HISTORY_MONTHS = 3;

    private const UNUSUAL_MIN_TOTAL_HISTORY = 12;

    private const UNUSUAL_MIN_CATEGORY_HISTORY = 8;

    private const UNUSUAL_MULTIPLIER = 3;

    private const UNUSUAL_MIN_AMOUNT = 100000;

    private const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function __construct(
        private readonly ReportService $reports,
        private readonly BudgetProgressService $budgetProgress,
    ) {}

    /**
     * Generate at most three prioritized insights for the given user.
     *
     * @return array{
     *     generated_at: string,
     *     timezone: string,
     *     period: array{key: string, label: string, from: string, to: string, timezone: string},
     *     comparison: array{basis: string, from: string, to: string},
     *     limit: int,
     *     has_data: bool,
     *     insights: list<array<string, mixed>>
     * }
     */
    public function forUser(User $user): array
    {
        $now = Carbon::now(self::TIMEZONE);
        $today = $now->copy()->startOfDay();
        $periodStart = $today->copy()->startOfMonth();
        $periodEnd = $today;

        $summary = $this->reports->summary($user, $periodStart, $periodEnd);
        $categoryChanges = $this->reports->categoryChanges($user, $periodStart, $periodEnd, 'expense');

        $period = [
            'key' => 'current_month',
            'label' => 'Bulan ini ('.$this->monthLabel($periodStart).')',
            'from' => $periodStart->toDateString(),
            'to' => $periodEnd->toDateString(),
            'timezone' => self::TIMEZONE,
        ];

        $comparison = [
            'basis' => (string) $summary['comparison_basis'],
            'from' => (string) $summary['previous']['from'],
            'to' => (string) $summary['previous']['to'],
        ];

        $currentExpenseCount = (int) array_sum(array_column($categoryChanges, 'current_count'));
        $previousExpenseCount = (int) array_sum(array_column($categoryChanges, 'previous_count'));

        $candidates = [];

        $spending = $this->spendingChangeCandidate(
            $summary,
            $currentExpenseCount,
            $previousExpenseCount,
            $period,
            $comparison,
        );
        if ($spending !== null) {
            $candidates[] = $spending;
        }

        $budgetAlert = $this->budgetAlertCandidate($user, $periodStart);
        if ($budgetAlert !== null) {
            $candidates[] = $budgetAlert;
        }

        $unusual = $this->unusualSpendingCandidate($user, $periodStart, $periodEnd, $period);
        if ($unusual !== null) {
            $candidates[] = $unusual;
        }

        foreach ($this->categoryChangeCandidates($categoryChanges, $period, $comparison) as $categoryCandidate) {
            $candidates[] = $categoryCandidate;
        }

        $insights = $this->selectInsights($candidates);

        return [
            'generated_at' => $now->toIso8601String(),
            'timezone' => self::TIMEZONE,
            'period' => $period,
            'comparison' => $comparison,
            'limit' => self::MAX_INSIGHTS,
            'has_data' => (bool) $summary['has_data'],
            'insights' => $insights,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array{key: string, label: string, from: string, to: string, timezone: string}  $period
     * @param  array{basis: string, from: string, to: string}  $comparison
     * @return array<string, mixed>|null
     */
    private function spendingChangeCandidate(
        array $summary,
        int $currentCount,
        int $previousCount,
        array $period,
        array $comparison,
    ): ?array {
        $current = (int) $summary['expense'];
        $previous = (int) $summary['previous']['expense'];
        $percent = $summary['previous']['expense_change_percent'];

        if (! $summary['has_data'] || $current <= 0 || $previous <= 0 || $percent === null) {
            return null;
        }

        if (
            $currentCount < self::MIN_EXPENSE_TRANSACTIONS_PER_PERIOD
            || $previousCount < self::MIN_EXPENSE_TRANSACTIONS_PER_PERIOD
        ) {
            return null;
        }

        $delta = $current - $previous;
        $absPercent = abs((int) $percent);

        if (abs($delta) < self::SPENDING_CHANGE_MIN_DELTA || $absPercent < self::SPENDING_CHANGE_MIN_PERCENT) {
            return null;
        }

        $isIncrease = $delta > 0;
        $currentRange = $this->dateRangeLabel($period['from'], $period['to']);
        $previousRange = $this->dateRangeLabel($comparison['from'], $comparison['to']);
        $direction = $isIncrease ? 'naik' : 'turun';

        $description = 'Total pengeluaran '.$currentRange.' tercatat '.$this->rupiah($current)
            .' dari '.$currentCount.' transaksi, '.$direction.' '.$this->rupiah(abs($delta))
            .' ('.$absPercent.'%) dibanding '.$previousRange.' ('.$this->rupiah($previous)
            .' dari '.$previousCount.' transaksi).';

        if (! $isIncrease) {
            // A lower expense total is not evidence of increased savings.
            $description .= ' Angka ini hanya membandingkan pengeluaran, bukan pertumbuhan dana yang disimpan.';
        }

        $periodWithComparison = [
            'key' => $period['key'],
            'label' => $period['label'],
            'from' => $period['from'],
            'to' => $period['to'],
            'timezone' => self::TIMEZONE,
            'comparison' => [
                'basis' => $comparison['basis'],
                'from' => $comparison['from'],
                'to' => $comparison['to'],
            ],
        ];

        return [
            'subject' => 'expense_total',
            'insight' => $this->makeInsight('expense_total', [
                'type' => $isIncrease ? 'spending_change' : 'positive_progress',
                'title' => 'Pengeluaran '.$direction.' '.$absPercent.'% dibanding periode setara sebelumnya',
                'description' => $description,
                'severity' => $isIncrease ? 'attention' : 'positive',
                'priority' => $isIncrease ? 80 : 60,
                'period' => $periodWithComparison,
                'calculation_basis' => 'Perbandingan total pengeluaran periode berjalan dengan periode setara sebelumnya (ReportService::summary, basis '
                    .$comparison['basis'].'). Minimal 2 transaksi pengeluaran di setiap periode; perubahan signifikan minimal '
                    .self::SPENDING_CHANGE_MIN_PERCENT.'% dan Rp'.number_format(self::SPENDING_CHANGE_MIN_DELTA, 0, ',', '.').'.',
                'source' => [
                    'service' => 'ReportService::summary',
                    'record_count' => (int) $summary['transaction_count'],
                ],
                'supporting_metrics' => [
                    $this->currencyMetric('current_expense', 'Pengeluaran periode ini', $current),
                    $this->currencyMetric('previous_expense', 'Pengeluaran periode setara sebelumnya', $previous),
                    $this->currencyMetric('expense_delta', 'Selisih nominal pengeluaran', $delta),
                    $this->percentMetric('expense_change_percent', 'Persentase perubahan pengeluaran', (int) $percent),
                    $this->countMetric('current_transaction_count', 'Jumlah transaksi pengeluaran periode ini', $currentCount),
                    $this->countMetric('previous_transaction_count', 'Jumlah transaksi pengeluaran periode sebelumnya', $previousCount),
                ],
                'evidence' => [[
                    'kind' => 'period_comparison',
                    'current' => [
                        'from' => $period['from'],
                        'to' => $period['to'],
                        'expense' => $current,
                        'transaction_count' => $currentCount,
                    ],
                    'previous' => [
                        'from' => $comparison['from'],
                        'to' => $comparison['to'],
                        'expense' => $previous,
                        'transaction_count' => $previousCount,
                    ],
                    'delta' => $delta,
                    'percent' => (int) $percent,
                ]],
            ]),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function budgetAlertCandidate(User $user, Carbon $monthStart): ?array
    {
        $budgets = $user->budgets()
            ->with(['category:id,name', 'wallet:id,name'])
            ->where('year', $monthStart->year)
            ->where('month', $monthStart->month)
            ->orderBy('id')
            ->get();

        if ($budgets->isEmpty()) {
            return null;
        }

        $spentByBudget = $this->budgetProgress->forBudgets($budgets);
        $flagged = [];
        $overCount = 0;
        $warningCount = 0;
        $highestPercent = 0;

        foreach ($budgets as $budget) {
            $limit = (int) $budget->limit_amount;
            $spent = (int) ($spentByBudget[$budget->id] ?? 0);
            $status = BudgetProgressService::status($spent, $limit);

            if ($status === 'healthy') {
                continue;
            }

            if ($status === 'over') {
                $overCount++;
            } else {
                $warningCount++;
            }

            $percent = BudgetProgressService::percent($spent, $limit);
            $highestPercent = max($highestPercent, $percent);

            $flagged[] = [
                'budget' => $budget,
                'limit_amount' => $limit,
                'spent' => $spent,
                'remaining' => $limit - $spent,
                'percent' => $percent,
                'status' => $status,
            ];
        }

        if ($flagged === []) {
            return null;
        }

        // Most severe first: over limit, then higher usage, then larger limit.
        usort($flagged, function (array $a, array $b) {
            $rankA = $a['status'] === 'over' ? 0 : 1;
            $rankB = $b['status'] === 'over' ? 0 : 1;

            return [$rankA, $b['percent'], $b['spent'], $a['budget']->id]
                <=> [$rankB, $a['percent'], $a['spent'], $b['budget']->id];
        });

        $monthLabel = $this->monthLabel($monthStart);
        $evidence = [];
        $sentences = [];

        foreach ($flagged as $index => $item) {
            $budget = $item['budget'];
            $scope = $this->budgetScope($budget);
            $categoryName = $budget->category?->name;
            $walletName = $budget->wallet?->name;
            $scopeLabel = $this->budgetScopeLabel($scope, $categoryName, $walletName);

            $evidence[] = [
                'kind' => 'budget',
                'scope' => $scope,
                'category' => $categoryName,
                'wallet' => $walletName,
                'month' => $monthLabel,
                'limit_amount' => $item['limit_amount'],
                'spent' => $item['spent'],
                'remaining' => $item['remaining'],
                'percent' => $item['percent'],
                'status' => $item['status'],
            ];

            if ($index >= 3) {
                continue;
            }

            if ($item['status'] === 'over') {
                $sentences[] = 'Anggaran '.$scopeLabel.' '.$monthLabel.' sudah melewati batas: terpakai '
                    .$this->rupiah($item['spent']).' dari '.$this->rupiah($item['limit_amount'])
                    .', kelebihan '.$this->rupiah(abs($item['remaining'])).'.';
            } else {
                $sentences[] = 'Anggaran '.$scopeLabel.' '.$monthLabel.' sudah terpakai '.$item['percent']
                    .'% dari batas '.$this->rupiah($item['limit_amount']).' (terpakai '
                    .$this->rupiah($item['spent']).', sisa '.$this->rupiah($item['remaining']).').';
            }
        }

        $description = implode(' ', $sentences);

        if (count($flagged) > 3) {
            $description .= ' Masih ada '.(count($flagged) - 3).' anggaran lain yang mendekati atau melewati batas.';
        }

        $hasOver = $overCount > 0;
        $title = $hasOver
            ? $overCount.' anggaran sudah melewati batas'
            : $warningCount.' anggaran mendekati batas';

        return [
            'subject' => 'budget_alerts',
            'insight' => $this->makeInsight('budget_alerts', [
                'type' => 'budget_alert',
                'title' => $title,
                'description' => $description,
                'severity' => $hasOver ? 'warning' : 'attention',
                'priority' => $hasOver ? 100 : 90,
                'period' => [
                    'key' => 'current_month',
                    'label' => $monthLabel,
                    'from' => $monthStart->toDateString(),
                    'to' => $monthStart->copy()->endOfMonth()->toDateString(),
                    'timezone' => self::TIMEZONE,
                ],
                'calculation_basis' => 'Perbandingan pengeluaran aktual terhadap batas anggaran bulan berjalan per kombinasi kategori/dompet (BudgetProgressService::forBudgets). Status mengikuti aturan anggaran: warning mulai 80% dan over bila pengeluaran melebihi batas.',
                'source' => [
                    'service' => 'BudgetProgressService::forBudgets',
                    'record_count' => count($flagged),
                ],
                'supporting_metrics' => [
                    $this->countMetric('flagged_budget_count', 'Jumlah anggaran yang perlu diperhatikan', count($flagged)),
                    $this->countMetric('over_budget_count', 'Jumlah anggaran terlampaui', $overCount),
                    $this->countMetric('near_limit_budget_count', 'Jumlah anggaran mendekati batas', $warningCount),
                    $this->percentMetric('highest_budget_usage_percent', 'Persentase penggunaan anggaran tertinggi', $highestPercent),
                ],
                'evidence' => $evidence,
            ]),
        ];
    }

    /**
     * @param  array{key: string, label: string, from: string, to: string, timezone: string}  $period
     * @return array<string, mixed>|null
     */
    private function unusualSpendingCandidate(User $user, Carbon $periodStart, Carbon $periodEnd, array $period): ?array
    {
        $historyStart = $periodStart->copy()->subMonthsNoOverflow(self::UNUSUAL_HISTORY_MONTHS);
        $historyEnd = $periodStart->copy()->subDay();

        $historyRows = DB::table('transactions')
            ->join('categories', function ($join) {
                $join->on('categories.id', '=', 'transactions.category_id')
                    ->on('categories.user_id', '=', 'transactions.user_id');
            })
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', 'expense')
            ->whereNull('transactions.deleted_at')
            ->whereBetween('transactions.transaction_date', [
                $historyStart->toDateString(),
                $historyEnd->toDateString(),
            ])
            ->select('transactions.category_id', 'transactions.amount', 'transactions.transaction_date')
            ->get();

        if ($historyRows->count() < self::UNUSUAL_MIN_TOTAL_HISTORY) {
            return null;
        }

        $historyMonths = [];
        $amountsByCategory = [];

        foreach ($historyRows as $row) {
            $date = (string) $row->transaction_date;
            $historyMonths[substr($date, 0, 7)] = true;
            $amountsByCategory[(int) $row->category_id][] = (int) $row->amount;
        }

        if (count($historyMonths) < self::UNUSUAL_MIN_HISTORY_MONTHS) {
            return null;
        }

        $eligible = array_filter(
            $amountsByCategory,
            fn (array $amounts) => count($amounts) >= self::UNUSUAL_MIN_CATEGORY_HISTORY,
        );

        if ($eligible === []) {
            return null;
        }

        ksort($eligible);

        $currentRows = DB::table('transactions')
            ->join('categories', function ($join) {
                $join->on('categories.id', '=', 'transactions.category_id')
                    ->on('categories.user_id', '=', 'transactions.user_id');
            })
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', 'expense')
            ->whereNull('transactions.deleted_at')
            ->whereBetween('transactions.transaction_date', [
                $periodStart->toDateString(),
                $periodEnd->toDateString(),
            ])
            ->whereIn('transactions.category_id', array_keys($eligible))
            ->orderByDesc('transactions.amount')
            ->orderByDesc('transactions.transaction_date')
            ->orderByDesc('transactions.id')
            ->select(
                'transactions.id',
                'transactions.amount',
                'transactions.transaction_date',
                'transactions.notes',
                'transactions.category_id',
                'categories.name AS category_name',
            )
            ->get();

        if ($currentRows->isEmpty()) {
            return null;
        }

        $best = null;

        foreach ($currentRows as $row) {
            $amount = (int) $row->amount;
            $categoryId = (int) $row->category_id;
            $amounts = $eligible[$categoryId] ?? null;

            if ($amounts === null || $amount < self::UNUSUAL_MIN_AMOUNT) {
                continue;
            }

            $median = $this->median($amounts);

            if ($median <= 0 || $amount < $median * self::UNUSUAL_MULTIPLIER) {
                continue;
            }

            $ratioPercent = intdiv($amount * 100, $median);
            $historyCount = count($amounts);

            if (
                $best === null
                || $ratioPercent > $best['ratio_percent']
                || ($ratioPercent === $best['ratio_percent'] && $amount > $best['amount'])
            ) {
                $best = [
                    'amount' => $amount,
                    'transaction_date' => (string) $row->transaction_date,
                    'notes' => \is_string($row->notes) ? $row->notes : null,
                    'category' => (string) $row->category_name,
                    'median' => $median,
                    'history_count' => $historyCount,
                    'ratio_percent' => $ratioPercent,
                    'multiple' => intdiv($amount, $median),
                ];
            }
        }

        if ($best === null) {
            return null;
        }

        $dateLabel = $this->formatDateId(
            Carbon::createFromFormat('Y-m-d', $best['transaction_date'], self::TIMEZONE)->startOfDay()
        );

        $description = 'Transaksi pengeluaran '.$this->rupiah($best['amount']).' pada '.$dateLabel
            .' di kategori '.$best['category'].' tercatat sekitar '.$best['multiple']
            .' kali median transaksi kategori tersebut selama '.self::UNUSUAL_HISTORY_MONTHS
            .' bulan sebelumnya ('.$this->rupiah($best['median']).' dari '.$best['history_count']
            .' transaksi). Periksa kembali apakah transaksi ini sudah sesuai rencana.';

        return [
            'subject' => 'unusual:'.$best['category'],
            'insight' => $this->makeInsight('unusual:'.$best['category'], [
                'type' => 'unusual_spending',
                'title' => 'Pengeluaran tidak biasa di kategori '.$best['category'],
                'description' => $description,
                'severity' => 'attention',
                'priority' => 85,
                'period' => $period,
                'calculation_basis' => 'Nominal satu transaksi pengeluaran periode berjalan dibanding median transaksi kategori yang sama selama '
                    .self::UNUSUAL_HISTORY_MONTHS.' bulan lengkap sebelumnya. Syarat data: minimal '
                    .self::UNUSUAL_MIN_TOTAL_HISTORY.' transaksi historis total, minimal '
                    .self::UNUSUAL_MIN_CATEGORY_HISTORY.' transaksi per kategori, dan minimal '
                    .self::UNUSUAL_MIN_HISTORY_MONTHS.' bulan berbeda; ambang minimal '
                    .self::UNUSUAL_MULTIPLIER.'x median dan Rp'.number_format(self::UNUSUAL_MIN_AMOUNT, 0, ',', '.').'.',
                'source' => [
                    'service' => 'ProactiveInsightService::unusualSpending',
                    'record_count' => $best['history_count'],
                ],
                'supporting_metrics' => [
                    $this->currencyMetric('transaction_amount', 'Nominal transaksi', $best['amount']),
                    $this->currencyMetric('historical_median', 'Median transaksi historis kategori', $best['median']),
                    $this->countMetric('historical_transaction_count', 'Jumlah transaksi historis kategori', $best['history_count']),
                    $this->percentMetric('ratio_to_median_percent', 'Rasio nominal terhadap median', $best['ratio_percent']),
                ],
                'evidence' => [[
                    'kind' => 'transaction',
                    'transaction_date' => $best['transaction_date'],
                    'amount' => $best['amount'],
                    'notes' => $best['notes'],
                    'category' => $best['category'],
                    'historical_period' => [
                        'from' => $historyStart->toDateString(),
                        'to' => $historyEnd->toDateString(),
                    ],
                    'historical_transaction_count' => $best['history_count'],
                    'historical_median' => $best['median'],
                    'ratio_percent' => $best['ratio_percent'],
                ]],
            ]),
            // The same large transaction must not also be reported as a separate
            // category-change insight for that category.
            'suppresses_subject' => 'category:'.$best['category'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     * @param  array{key: string, label: string, from: string, to: string, timezone: string}  $period
     * @param  array{basis: string, from: string, to: string}  $comparison
     * @return list<array<string, mixed>>
     */
    private function categoryChangeCandidates(array $changes, array $period, array $comparison): array
    {
        $significant = array_values(array_filter($changes, function (array $row) {
            $previous = (int) $row['previous_amount'];
            $percent = $row['change_percent'];

            if ($previous <= 0 || $percent === null) {
                return false;
            }

            return abs((int) $row['delta_amount']) >= self::CATEGORY_CHANGE_MIN_DELTA
                && abs((int) $percent) >= self::CATEGORY_CHANGE_MIN_PERCENT;
        }));

        if ($significant === []) {
            return [];
        }

        usort($significant, function (array $a, array $b) {
            return [abs((int) $b['delta_amount']), (int) $a['category_id']]
                <=> [abs((int) $a['delta_amount']), (int) $b['category_id']];
        });

        $periodWithComparison = [
            'key' => $period['key'],
            'label' => $period['label'],
            'from' => $period['from'],
            'to' => $period['to'],
            'timezone' => self::TIMEZONE,
            'comparison' => [
                'basis' => $comparison['basis'],
                'from' => $comparison['from'],
                'to' => $comparison['to'],
            ],
        ];

        $candidates = [];

        foreach (array_slice($significant, 0, self::MAX_CATEGORY_CHANGE_INSIGHTS) as $row) {
            $name = (string) $row['name'];
            $current = (int) $row['current_amount'];
            $previous = (int) $row['previous_amount'];
            $delta = (int) $row['delta_amount'];
            $percent = (int) $row['change_percent'];
            $currentCount = (int) $row['current_count'];
            $previousCount = (int) $row['previous_count'];
            $countDelta = (int) $row['count_delta'];
            $isIncrease = $delta > 0;
            $direction = $isIncrease ? 'naik' : 'turun';

            if ($countDelta > 0) {
                $frequency = 'Jumlah transaksi bertambah dari '.$previousCount.' menjadi '.$currentCount.'.';
            } elseif ($countDelta < 0) {
                $frequency = 'Jumlah transaksi berkurang dari '.$previousCount.' menjadi '.$currentCount.'.';
            } else {
                $frequency = 'Jumlah transaksi tetap '.$currentCount.'.';
            }

            $description = 'Pengeluaran kategori '.$name.' '.$direction.' '.$this->rupiah(abs($delta))
                .' ('.abs($percent).'%) dari '.$this->rupiah($previous).' menjadi '.$this->rupiah($current)
                .'. '.$frequency;

            if (! $isIncrease) {
                $description .= ' Ini hanya menggambarkan perubahan pengeluaran kategori.';
            }

            $candidates[] = [
                'subject' => 'category:'.$name,
                'insight' => $this->makeInsight('category:'.$name, [
                    'type' => 'category_change',
                    'title' => $name.' '.$direction.' '.abs($percent).'% dibanding periode setara sebelumnya',
                    'description' => $description,
                    'severity' => $isIncrease ? 'attention' : 'positive',
                    'priority' => $isIncrease ? 70 : 55,
                    'period' => $periodWithComparison,
                    'calculation_basis' => 'Total pengeluaran per kategori (termasuk alokasi split tanpa hitung ganda) pada periode berjalan dibanding periode setara sebelumnya (ReportService::categoryChanges). Nominal dan jumlah transaksi dihitung terpisah; ambang signifikansi minimal '
                        .self::CATEGORY_CHANGE_MIN_PERCENT.'% dan Rp'.number_format(self::CATEGORY_CHANGE_MIN_DELTA, 0, ',', '.').'.',
                    'source' => [
                        'service' => 'ReportService::categoryChanges',
                        'record_count' => $currentCount,
                    ],
                    'supporting_metrics' => [
                        $this->currencyMetric('current_amount', 'Pengeluaran kategori periode ini', $current),
                        $this->currencyMetric('previous_amount', 'Pengeluaran kategori periode sebelumnya', $previous),
                        $this->currencyMetric('delta_amount', 'Selisih nominal kategori', $delta),
                        $this->percentMetric('change_percent', 'Persentase perubahan nominal', $percent),
                        $this->countMetric('current_transaction_count', 'Jumlah transaksi kategori periode ini', $currentCount),
                        $this->countMetric('previous_transaction_count', 'Jumlah transaksi kategori periode sebelumnya', $previousCount),
                    ],
                    'evidence' => [[
                        'kind' => 'category',
                        'category' => $name,
                        'icon_key' => $row['icon_key'],
                        'current' => [
                            'amount' => $current,
                            'transaction_count' => $currentCount,
                        ],
                        'previous' => [
                            'amount' => $previous,
                            'transaction_count' => $previousCount,
                        ],
                        'delta_amount' => $delta,
                        'change_percent' => $percent,
                        'transaction_count_delta' => $countDelta,
                    ]],
                ]),
            ];
        }

        return $candidates;
    }

    /**
     * @param  list<array{subject: string, insight: array<string, mixed>, suppresses_subject?: string}>  $candidates
     * @return list<array<string, mixed>>
     */
    private function selectInsights(array $candidates): array
    {
        usort($candidates, function (array $a, array $b) {
            return [$b['insight']['priority'], $a['insight']['id']]
                <=> [$a['insight']['priority'], $b['insight']['id']];
        });

        $selected = [];
        $seenIds = [];
        $suppressedSubjects = [];

        foreach ($candidates as $candidate) {
            if (count($selected) >= self::MAX_INSIGHTS) {
                break;
            }

            $insight = $candidate['insight'];
            $id = (string) $insight['id'];
            $subject = (string) $candidate['subject'];

            if (isset($seenIds[$id]) || isset($suppressedSubjects[$subject])) {
                continue;
            }

            $selected[] = $insight;
            $seenIds[$id] = true;

            $suppress = $candidate['suppresses_subject'] ?? null;
            if (\is_string($suppress) && $suppress !== '') {
                $suppressedSubjects[$suppress] = true;
            }
        }

        return $selected;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function makeInsight(string $subject, array $data): array
    {
        $id = 'pi_'.substr(
            hash('sha256', $data['type'].'|'.$subject.'|'.$data['period']['from'].'|'.$data['period']['to']),
            0,
            24,
        );

        return [
            'id' => $id,
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'],
            'severity' => $data['severity'],
            'priority' => $data['priority'],
            'period' => $data['period'],
            'calculation_basis' => $data['calculation_basis'],
            'source' => $data['source'],
            'supporting_metrics' => $data['supporting_metrics'],
            'evidence' => $data['evidence'],
        ];
    }

    /**
     * @return array{key: string, label: string, value: int, unit: string, currency: string}
     */
    private function currencyMetric(string $key, string $label, int $value): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'unit' => 'currency',
            'currency' => 'IDR',
        ];
    }

    /**
     * @return array{key: string, label: string, value: int, unit: string}
     */
    private function percentMetric(string $key, string $label, int $value): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'unit' => 'percent',
        ];
    }

    /**
     * @return array{key: string, label: string, value: int, unit: string}
     */
    private function countMetric(string $key, string $label, int $value): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'unit' => 'count',
        ];
    }

    /**
     * @param  list<int>  $values
     */
    private function median(array $values): int
    {
        sort($values, SORT_NUMERIC);
        $count = count($values);

        if ($count === 0) {
            return 0;
        }

        $middle = intdiv($count, 2);

        if ($count % 2 === 1) {
            return (int) $values[$middle];
        }

        return intdiv((int) $values[$middle - 1] + (int) $values[$middle], 2);
    }

    private function budgetScope(Budget $budget): string
    {
        if ($budget->category_id !== null && $budget->wallet_id !== null) {
            return 'category_wallet';
        }

        if ($budget->category_id !== null) {
            return 'category';
        }

        return 'wallet';
    }

    private function budgetScopeLabel(string $scope, ?string $category, ?string $wallet): string
    {
        if ($scope === 'category_wallet') {
            return 'kategori '.($category ?? '-').' di dompet '.($wallet ?? '-');
        }

        if ($scope === 'category') {
            return 'kategori '.($category ?? '-');
        }

        return 'dompet '.($wallet ?? '-');
    }

    private function monthLabel(Carbon $date): string
    {
        return self::MONTH_NAMES[(int) $date->month].' '.$date->year;
    }

    private function formatDateId(Carbon $date): string
    {
        return $date->day.' '.self::MONTH_NAMES[(int) $date->month].' '.$date->year;
    }

    private function dateRangeLabel(string $from, string $to): string
    {
        $fromDate = Carbon::createFromFormat('Y-m-d', $from, self::TIMEZONE)->startOfDay();
        $toDate = Carbon::createFromFormat('Y-m-d', $to, self::TIMEZONE)->startOfDay();

        if ($fromDate->isSameDay($toDate)) {
            return $this->formatDateId($fromDate);
        }

        if ($fromDate->isSameMonth($toDate)) {
            return $fromDate->day.'–'.$toDate->day.' '.self::MONTH_NAMES[(int) $fromDate->month].' '.$fromDate->year;
        }

        return $this->formatDateId($fromDate).'–'.$this->formatDateId($toDate);
    }

    private function rupiah(int $amount): string
    {
        return 'Rp'.number_format(abs($amount), 0, ',', '.');
    }
}
