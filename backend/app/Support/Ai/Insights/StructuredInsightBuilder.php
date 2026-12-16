<?php

namespace App\Support\Ai\Insights;

/**
 * Menyusun insight finansial terstruktur dari hasil financial tool backend.
 *
 * Prinsip utama: seluruh angka finansial dan referensi transaksi berasal dari
 * hasil tool yang sudah dieksekusi backend, bukan dari teks model. Teks model
 * hanya ditempatkan pada bagian "interpretation" agar fakta terhitung tetap
 * terpisah dari tafsiran AI.
 *
 * Identitas internal database (transaction_id, category_id, wallet_id) sengaja
 * tidak disertakan; hanya label yang dibutuhkan untuk tampilan.
 */
class StructuredInsightBuilder
{
    public const VERSION = 1;

    private const TYPE_BY_TOOL = [
        'get_financial_summary' => 'financial_summary',
        'get_category_breakdown' => 'category_breakdown',
        'get_wallet_activity' => 'wallet_activity',
        'get_largest_expense' => 'largest_expense',
        'get_recent_transactions' => 'recent_transactions',
        'get_spending_trends' => 'spending_trends',
        'get_financial_insights' => 'proactive_insights',
    ];

    /**
     * @param  list<array{name: string, result: array<string, mixed>}>  $executedTools
     * @return array<string, mixed>|null Null bila tidak ada tool yang berhasil.
     */
    public function build(array $executedTools, string $interpretation): ?array
    {
        $sources = [];

        foreach ($executedTools as $executed) {
            $name = $executed['name'] ?? null;
            $result = $executed['result'] ?? null;

            if (! \is_string($name) || ! \is_array($result)) {
                continue;
            }

            $source = $this->sourceFor($name, $result);

            if ($source !== null) {
                $sources[] = $source;
            }
        }

        if ($sources === []) {
            return null;
        }

        $tools = array_values(array_unique(array_column($sources, 'tool')));
        // Beberapa sumber berarti beberapa hasil tool, termasuk saat tool yang
        // sama dipanggil untuk periode berbeda (misalnya perbandingan bulan).
        // Sumber tersebut harus tetap ditampilkan terpisah agar periode dan
        // metriknya tidak tercampur.
        $type = \count($sources) === 1 ? $sources[0]['insight_type'] : 'combined';

        $period = null;
        $hasData = false;
        $metrics = [];
        $breakdown = [];
        $references = [];
        $series = [];
        $proactiveInsights = [];

        foreach ($sources as $source) {
            if ($period === null && $source['period'] !== null) {
                $period = $source['period'];
            }

            $hasData = $hasData || $source['has_data'];
            $metrics = array_merge($metrics, $source['metrics']);
            $breakdown = array_merge($breakdown, $source['breakdown']);
            $references = array_merge($references, $source['references']);

            if (\is_array($source['series'] ?? null)) {
                $series[] = $source['series'];
            }

            if (\is_array($source['proactive_insights'] ?? null)) {
                $proactiveInsights = array_merge($proactiveInsights, $source['proactive_insights']);
            }
        }

        $insight = [
            'version' => self::VERSION,
            'type' => $type,
            'facts_origin' => 'backend_financial_tools',
            'period' => $period,
            'source_tools' => $tools,
            // Jumlah catatan hanya bermakna bila berasal dari satu sumber.
            'record_count' => \count($sources) === 1 ? $sources[0]['record_count'] : null,
            'has_data' => $hasData,
            'metrics' => $metrics,
            'breakdown' => $breakdown,
            'references' => $references,
            'sources' => $sources,
            'interpretation' => $interpretation,
        ];

        // Deret waktu hanya ditambahkan bila ada tool tren, sehingga kontrak
        // insight lama tetap sama untuk sumber lain.
        if ($series !== []) {
            $insight['series'] = $series;
        }

        // Insight proaktif hanya ditambahkan bila tool insight dipakai.
        if ($proactiveInsights !== []) {
            $insight['proactive_insights'] = $proactiveInsights;
        }

        return $insight;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>|null
     */
    private function sourceFor(string $name, array $result): ?array
    {
        return match ($name) {
            'get_financial_summary' => $this->summarySource($result),
            'get_category_breakdown' => $this->categorySource($result),
            'get_wallet_activity' => $this->walletSource($result),
            'get_largest_expense' => $this->largestExpenseSource($result),
            'get_recent_transactions' => $this->recentTransactionsSource($result),
            'get_spending_trends' => $this->spendingTrendsSource($result),
            'get_financial_insights' => $this->proactiveInsightsSource($result),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function summarySource(array $result): array
    {
        $tool = 'get_financial_summary';
        $previous = \is_array($result['previous'] ?? null) ? $result['previous'] : [];
        $metrics = [];

        foreach ([
            ['key' => 'income', 'label' => 'Pemasukan', 'value' => $result['income'] ?? null, 'trend' => $previous['income_change_percent'] ?? null],
            ['key' => 'expense', 'label' => 'Pengeluaran', 'value' => $result['expense'] ?? null, 'trend' => $previous['expense_change_percent'] ?? null],
            ['key' => 'net', 'label' => 'Arus kas bersih', 'value' => $result['net'] ?? null, 'trend' => $previous['net_change_percent'] ?? null],
        ] as $metric) {
            $amount = $this->amount($metric['value']);

            if ($amount !== null) {
                $metrics[] = $this->metric($metric['key'], $metric['label'], $amount, $tool, $this->percent($metric['trend']));
            }
        }

        return [
            'tool' => $tool,
            'insight_type' => 'financial_summary',
            'period' => $this->period($result['period'] ?? null),
            'record_count' => $this->count($result['transaction_count'] ?? null),
            'has_data' => (bool) ($result['has_data'] ?? false),
            'metrics' => $metrics,
            'breakdown' => [],
            'references' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function categorySource(array $result): array
    {
        $tool = 'get_category_breakdown';
        $type = \in_array($result['type'] ?? null, ['income', 'expense'], true) ? $result['type'] : 'expense';
        $rows = \is_array($result['categories'] ?? null) ? $result['categories'] : [];

        $breakdown = [];
        $total = 0;
        $recordCount = 0;

        foreach ($rows as $row) {
            if (! \is_array($row)) {
                continue;
            }

            $amount = $this->amount($row['amount'] ?? null);

            if ($amount === null) {
                continue;
            }

            $count = $this->count($row['count'] ?? null);
            $total += $amount;

            if ($count !== null) {
                $recordCount += $count;
            }

            $breakdown[] = [
                'kind' => 'category',
                'label' => \is_string($row['name'] ?? null) ? $row['name'] : 'Tanpa kategori',
                'amount' => $amount,
                'count' => $count,
                'share_percent' => $this->percent($row['share_percent'] ?? null),
                'source_tool' => $tool,
            ];
        }

        $metrics = $breakdown === []
            ? []
            : [$this->metric(
                'total',
                $type === 'income' ? 'Total pemasukan kategori' : 'Total pengeluaran kategori',
                $total,
                $tool,
            )];

        return [
            'tool' => $tool,
            'insight_type' => 'category_breakdown',
            'period' => $this->period($result['period'] ?? null),
            'record_count' => $recordCount,
            'has_data' => (bool) ($result['has_data'] ?? ($breakdown !== [])),
            'metrics' => $metrics,
            'breakdown' => $breakdown,
            'references' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function walletSource(array $result): array
    {
        $tool = 'get_wallet_activity';
        $rows = \is_array($result['wallets'] ?? null) ? $result['wallets'] : [];

        $breakdown = [];
        $recordCount = 0;

        foreach ($rows as $row) {
            if (! \is_array($row)) {
                continue;
            }

            $balance = $this->amount($row['balance'] ?? null);

            if ($balance === null) {
                continue;
            }

            $count = $this->count($row['transaction_count'] ?? null);

            if ($count !== null) {
                $recordCount += $count;
            }

            $breakdown[] = [
                'kind' => 'wallet',
                'label' => \is_string($row['name'] ?? null) ? $row['name'] : 'Dompet',
                'amount' => $balance,
                'income' => $this->amount($row['income'] ?? null),
                'expense' => $this->amount($row['expense'] ?? null),
                'transfer_in' => $this->amount($row['transfer_in'] ?? null),
                'transfer_out' => $this->amount($row['transfer_out'] ?? null),
                'count' => $count,
                'source_tool' => $tool,
            ];
        }

        $totalBalance = $this->amount($result['total_current_balance'] ?? null);
        $metrics = $totalBalance === null
            ? []
            : [$this->metric('total_current_balance', 'Total saldo dompet', $totalBalance, $tool)];

        return [
            'tool' => $tool,
            'insight_type' => 'wallet_activity',
            'period' => $this->period($result['period'] ?? null),
            'record_count' => $recordCount,
            'has_data' => (bool) ($result['has_data'] ?? ($breakdown !== [])),
            'metrics' => $metrics,
            'breakdown' => $breakdown,
            'references' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function largestExpenseSource(array $result): array
    {
        $tool = 'get_largest_expense';
        $row = \is_array($result['largest_expense'] ?? null) ? $result['largest_expense'] : null;
        $reference = $row === null ? null : $this->transactionReference($row, $tool);
        $amount = $reference['amount'] ?? null;

        return [
            'tool' => $tool,
            'insight_type' => 'largest_expense',
            'period' => $this->period($result['period'] ?? null),
            'record_count' => $reference === null ? 0 : 1,
            'has_data' => $reference !== null,
            'metrics' => $amount === null
                ? []
                : [$this->metric('largest_expense', 'Pengeluaran terbesar', $amount, $tool)],
            'breakdown' => [],
            'references' => $reference === null ? [] : [$reference],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function recentTransactionsSource(array $result): array
    {
        $tool = 'get_recent_transactions';
        $rows = \is_array($result['transactions'] ?? null) ? $result['transactions'] : [];

        $references = [];

        foreach ($rows as $row) {
            if (! \is_array($row)) {
                continue;
            }

            $reference = $this->transactionReference($row, $tool);

            if ($reference !== null) {
                $references[] = $reference;
            }
        }

        return [
            'tool' => $tool,
            'insight_type' => 'recent_transactions',
            'period' => $this->period($result['period'] ?? null),
            'record_count' => \count($references),
            'has_data' => (bool) ($result['has_data'] ?? ($references !== [])),
            'metrics' => [],
            'breakdown' => [],
            'references' => $references,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function spendingTrendsSource(array $result): array
    {
        $tool = 'get_spending_trends';
        $metrics = [];

        $average = $this->amount($result['average_expense'] ?? null);
        if ($average !== null) {
            $metrics[] = $this->metric(
                'average_monthly_expense',
                'Rata-rata pengeluaran bulanan (bulan lengkap)',
                $average,
                $tool,
            );
        }

        $highest = $this->monthExpense($result['highest_expense_month'] ?? null);
        if ($highest !== null) {
            $metric = $this->metric('highest_expense_month', 'Pengeluaran bulan tertinggi', $highest['amount'], $tool);
            $metric['month'] = $highest['month'];
            $metrics[] = $metric;
        }

        $lowest = $this->monthExpense($result['lowest_expense_month'] ?? null);
        if ($lowest !== null) {
            $metric = $this->metric('lowest_expense_month', 'Pengeluaran bulan terendah', $lowest['amount'], $tool);
            $metric['month'] = $lowest['month'];
            $metrics[] = $metric;
        }

        $monthly = [];
        $rows = \is_array($result['monthly'] ?? null) ? $result['monthly'] : [];

        foreach ($rows as $row) {
            if (! \is_array($row)) {
                continue;
            }

            $month = $row['month'] ?? null;
            $income = $this->amount($row['income'] ?? null);
            $expense = $this->amount($row['expense'] ?? null);

            if (! \is_string($month) || $month === '' || $income === null || $expense === null) {
                continue;
            }

            $monthly[] = [
                'month' => $month,
                'income' => $income,
                'expense' => $expense,
                'is_partial' => (bool) ($row['is_partial'] ?? false),
                'source_tool' => $tool,
            ];
        }

        $weekday = [];
        $weekdayRows = \is_array($result['weekday_pattern'] ?? null) ? $result['weekday_pattern'] : [];

        foreach ($weekdayRows as $row) {
            if (! \is_array($row)) {
                continue;
            }

            $isoWeekday = $row['iso_weekday'] ?? null;
            $key = $row['key'] ?? null;
            $total = $this->amount($row['total'] ?? null);
            $count = $this->count($row['count'] ?? null);
            $averagePerOccurrence = $this->count($row['average_per_occurrence'] ?? null);

            if (
                ! \is_int($isoWeekday) || $isoWeekday < 1 || $isoWeekday > 7
                || ! \is_string($key) || $key === ''
                || $total === null || $count === null || $averagePerOccurrence === null
            ) {
                continue;
            }

            $weekday[] = [
                'iso_weekday' => $isoWeekday,
                'key' => $key,
                'total' => $total,
                'count' => $count,
                'average_per_occurrence' => $averagePerOccurrence,
                'source_tool' => $tool,
            ];
        }

        $partialMonths = [];
        $partialRows = \is_array($result['partial_months'] ?? null) ? $result['partial_months'] : [];

        foreach ($partialRows as $month) {
            if (\is_string($month) && $month !== '') {
                $partialMonths[] = $month;
            }
        }

        $period = $this->period($result['period'] ?? null);

        return [
            'tool' => $tool,
            'insight_type' => 'spending_trends',
            'period' => $period,
            'record_count' => null,
            'has_data' => (bool) ($result['has_data'] ?? ($monthly !== [])),
            'metrics' => $metrics,
            'breakdown' => [],
            'references' => [],
            'series' => [
                'source_tool' => $tool,
                'period' => $period,
                'monthly' => $monthly,
                'weekday_pattern' => $weekday,
                'month_over_month_change_percent' => $this->percent($result['month_over_month_change_percent'] ?? null),
                'partial_months' => $partialMonths,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function proactiveInsightsSource(array $result): array
    {
        $tool = 'get_financial_insights';
        $rows = \is_array($result['insights'] ?? null) ? $result['insights'] : [];
        $items = [];

        foreach ($rows as $row) {
            if (! \is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? null;
            $type = $row['type'] ?? null;
            $title = $row['title'] ?? null;
            $description = $row['description'] ?? null;

            if (
                ! \is_string($id) || $id === ''
                || ! \is_string($type) || $type === ''
                || ! \is_string($title) || $title === ''
                || ! \is_string($description) || $description === ''
            ) {
                continue;
            }

            $period = $this->period($row['period'] ?? null);
            if ($period !== null && \is_array($row['period'] ?? null)) {
                if (\is_string($row['period']['timezone'] ?? null)) {
                    $period['timezone'] = $row['period']['timezone'];
                }

                $comparison = $row['period']['comparison'] ?? null;
                if (\is_array($comparison)) {
                    $period['comparison'] = [
                        'basis' => \is_string($comparison['basis'] ?? null) ? $comparison['basis'] : null,
                        'from' => \is_string($comparison['from'] ?? null) ? $comparison['from'] : null,
                        'to' => \is_string($comparison['to'] ?? null) ? $comparison['to'] : null,
                    ];
                }
            }

            $metrics = \is_array($row['supporting_metrics'] ?? null) ? $row['supporting_metrics'] : [];
            $evidence = \is_array($row['evidence'] ?? null) ? $row['evidence'] : [];

            $items[] = [
                'id' => $id,
                'type' => $type,
                'title' => $title,
                'description' => $description,
                'severity' => \is_string($row['severity'] ?? null) ? $row['severity'] : null,
                'priority' => $this->count($row['priority'] ?? null),
                'period' => $period,
                'calculation_basis' => \is_string($row['calculation_basis'] ?? null) ? $row['calculation_basis'] : null,
                'source' => \is_array($row['source'] ?? null) ? $row['source'] : null,
                'supporting_metrics' => array_values(array_filter($metrics, 'is_array')),
                'evidence' => array_values(array_filter($evidence, 'is_array')),
            ];
        }

        return [
            'tool' => $tool,
            'insight_type' => 'proactive_insights',
            'period' => $this->period($result['period'] ?? null),
            'record_count' => null,
            'has_data' => (bool) ($result['has_data'] ?? false),
            'metrics' => [],
            'breakdown' => [],
            'references' => [],
            'proactive_insights' => $items,
        ];
    }

    /**
     * @return array{month: string, amount: int}|null
     */
    private function monthExpense(mixed $value): ?array
    {
        if (! \is_array($value)) {
            return null;
        }

        $month = $value['month'] ?? null;
        $amount = $this->amount($value['expense'] ?? null);

        if (! \is_string($month) || $month === '' || $amount === null) {
            return null;
        }

        return ['month' => $month, 'amount' => $amount];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function transactionReference(array $row, string $tool): ?array
    {
        $amount = $this->amount($row['amount'] ?? null);
        $date = $row['date'] ?? null;

        if ($amount === null || ! \is_string($date) || $date === '') {
            return null;
        }

        $category = \is_array($row['category'] ?? null) ? ($row['category']['name'] ?? null) : null;
        $wallet = \is_array($row['wallet'] ?? null) ? ($row['wallet']['name'] ?? null) : null;

        return [
            'type' => 'transaction',
            'direction' => \in_array($row['type'] ?? null, ['income', 'expense'], true) ? $row['type'] : null,
            'date' => $date,
            'amount' => $amount,
            'notes' => \is_string($row['notes'] ?? null) ? $row['notes'] : null,
            'category' => \is_string($category) ? $category : null,
            'wallet' => \is_string($wallet) ? $wallet : null,
            'source_tool' => $tool,
        ];
    }

    /**
     * @param  array<string, mixed>  $period
     * @return array{key: string|null, label: string|null, from: string, to: string}|null
     */
    private function period(mixed $period): ?array
    {
        if (! \is_array($period)) {
            return null;
        }

        $from = $period['from'] ?? null;
        $to = $period['to'] ?? null;

        if (! \is_string($from) || ! \is_string($to)) {
            return null;
        }

        return [
            'key' => \is_string($period['key'] ?? null) ? $period['key'] : null,
            'label' => \is_string($period['label'] ?? null) ? $period['label'] : null,
            'from' => $from,
            'to' => $to,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function metric(string $key, string $label, int $amount, string $tool, ?float $trendPercent = null): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'amount' => $amount,
            'currency' => 'IDR',
            'unit' => 'currency',
            'trend_percent' => $trendPercent,
            'source_tool' => $tool,
        ];
    }

    private function amount(mixed $value): ?int
    {
        return \is_int($value) ? $value : null;
    }

    private function count(mixed $value): ?int
    {
        return \is_int($value) && $value >= 0 ? $value : null;
    }

    private function percent(mixed $value): ?float
    {
        return \is_int($value) || \is_float($value) ? round((float) $value, 2) : null;
    }
}
