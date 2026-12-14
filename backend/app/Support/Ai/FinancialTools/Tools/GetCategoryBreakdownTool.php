<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Models\User;
use App\Services\ReportService;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;
use App\Support\Ai\FinancialTools\PeriodResolver;

class GetCategoryBreakdownTool extends AbstractFinancialTool
{
    private const CATEGORY_FIELDS = ['category_id', 'name', 'amount', 'count', 'average', 'share_percent'];

    public function __construct(
        private readonly ReportService $reports,
        private readonly PeriodResolver $periods,
    ) {}

    public function name(): string
    {
        return 'get_category_breakdown';
    }

    public function description(): string
    {
        return 'Rincian kategori pemasukan atau pengeluaran pada periode tertentu, lengkap dengan nominal, jumlah transaksi, rata-rata, dan persentase kontribusi. Mendukung split allocation tanpa menghitung ganda.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => PeriodResolver::schemaProperties() + [
                'type' => [
                    'type' => 'string',
                    'enum' => ['income', 'expense'],
                    'description' => 'Jenis kategori. Default expense.',
                ],
                'sort_by' => [
                    'type' => 'string',
                    'enum' => ['amount', 'count'],
                    'description' => 'Urutkan berdasarkan nominal terbesar (amount) atau jumlah transaksi terbanyak (count). Default amount.',
                ],
            ],
            'required' => ['period'],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return PeriodResolver::rules() + [
            'type' => ['sometimes', 'string', 'in:income,expense'],
            'sort_by' => ['sometimes', 'string', 'in:amount,count'],
        ];
    }

    public function messages(): array
    {
        return PeriodResolver::messages() + [
            'type.in' => 'Tipe kategori harus income atau expense.',
            'sort_by.in' => 'Urutan harus amount atau count.',
        ];
    }

    public function execute(User $user, array $input): array
    {
        $period = $this->periods->resolve($input);
        $type = (string) ($input['type'] ?? 'expense');
        $sortBy = (string) ($input['sort_by'] ?? 'amount');

        $breakdown = $this->reports->categoryBreakdown($user, $period->from, $period->to, $type);
        $byAmount = $this->mapCategories($breakdown['by_amount']);
        $byCount = $this->mapCategories($breakdown['by_count']);

        return [
            'period' => $period->toArray(),
            'type' => $type,
            'sort_by' => $sortBy,
            'has_data' => $byAmount !== [],
            'categories' => $sortBy === 'count' ? $byCount : $byAmount,
            'top_by_amount' => $byAmount[0] ?? null,
            'top_by_count' => $byCount[0] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function mapCategories(array $rows): array
    {
        return array_map(
            fn (array $row) => array_intersect_key($row, array_flip(self::CATEGORY_FIELDS)),
            $rows,
        );
    }
}
