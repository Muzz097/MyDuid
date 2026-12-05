<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Models\User;
use App\Services\ReportService;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;
use App\Support\Ai\FinancialTools\PeriodResolver;

class GetFinancialSummaryTool extends AbstractFinancialTool
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly PeriodResolver $periods,
    ) {}

    public function name(): string
    {
        return 'get_financial_summary';
    }

    public function description(): string
    {
        return 'Ringkasan pemasukan, pengeluaran, arus kas bersih, dan jumlah transaksi pengguna pada periode tertentu, termasuk perbandingan dengan periode sebelumnya bila tersedia.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => PeriodResolver::schemaProperties(),
            'required' => ['period'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return PeriodResolver::rules();
    }

    public function messages(): array
    {
        return PeriodResolver::messages();
    }

    public function execute(User $user, array $input): array
    {
        $period = $this->periods->resolve($input);
        $summary = $this->reports->summary($user, $period->from, $period->to);

        return [
            'period' => $period->toArray(),
            'income' => $summary['income'],
            'expense' => $summary['expense'],
            'net' => $summary['net'],
            'transaction_count' => $summary['transaction_count'],
            'has_data' => $summary['has_data'],
            'cash_flow' => $summary['cash_flow'],
            'comparison_basis' => $summary['comparison_basis'],
            'previous' => $summary['previous'] === null ? null : [
                'from' => $summary['previous']['from'],
                'to' => $summary['previous']['to'],
                'income' => $summary['previous']['income'],
                'expense' => $summary['previous']['expense'],
                'net' => $summary['previous']['net'],
                'income_change_percent' => $summary['previous']['income_change_percent'],
                'expense_change_percent' => $summary['previous']['expense_change_percent'],
                'net_change_percent' => $summary['previous']['net_change_percent'],
            ],
        ];
    }
}
