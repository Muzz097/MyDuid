<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Models\User;
use App\Services\ReportService;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;
use Carbon\Carbon;

/**
 * Tren pengeluaran historis pengguna.
 *
 * Seluruh perhitungan tren (rata-rata, bulan tertinggi/terendah, perubahan
 * antarbulan, dan ritme hari) berasal dari ReportService::trends(). Tool ini
 * hanya menambahkan metadata periode yang aman untuk ditampilkan.
 */
class GetSpendingTrendsTool extends AbstractFinancialTool
{
    public const DEFAULT_MONTHS = 6;

    public const MIN_MONTHS = 3;

    public const MAX_MONTHS = 12;

    public function __construct(private readonly ReportService $reports) {}

    public function name(): string
    {
        return 'get_spending_trends';
    }

    public function description(): string
    {
        return 'Tren pemasukan dan pengeluaran bulanan pengguna beserta rata-rata pengeluaran bulan lengkap, bulan pengeluaran tertinggi dan terendah, perubahan pengeluaran antarbulan, serta pola pengeluaran per hari dalam seminggu. Bulan berjalan ditandai sebagai data parsial.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'months' => [
                    'type' => 'integer',
                    'minimum' => self::MIN_MONTHS,
                    'maximum' => self::MAX_MONTHS,
                    'default' => self::DEFAULT_MONTHS,
                    'description' => 'Jumlah bulan analisis, 3 sampai 12. Default 6. Bulan berjalan selalu ditandai parsial.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [
            'months' => ['sometimes', 'integer', 'min:'.self::MIN_MONTHS, 'max:'.self::MAX_MONTHS],
        ];
    }

    public function messages(): array
    {
        return [
            'months.integer' => 'Jumlah bulan harus berupa angka bulat.',
            'months.min' => 'Jumlah bulan minimal '.self::MIN_MONTHS.'.',
            'months.max' => 'Jumlah bulan maksimal '.self::MAX_MONTHS.'.',
        ];
    }

    public function execute(User $user, array $input): array
    {
        $months = (int) ($input['months'] ?? self::DEFAULT_MONTHS);
        $trends = $this->reports->trends($user, $months);

        $monthly = $trends['monthly'];
        $partialMonths = array_values(array_map(
            fn (array $month) => $month['month'],
            array_filter($monthly, fn (array $month) => $month['is_partial'] === true),
        ));

        $weekdayPattern = $trends['weekday_rhythm'];
        $hasWeekdayData = false;
        foreach ($weekdayPattern as $day) {
            if (($day['count'] ?? 0) > 0) {
                $hasWeekdayData = true;
                break;
            }
        }

        return [
            'period' => $this->periodFor($monthly, $months),
            'months' => $months,
            'timezone' => 'Asia/Jakarta',
            'has_data' => $this->hasData($monthly),
            'monthly' => $monthly,
            'average_expense' => $trends['average_expense'],
            'highest_expense_month' => $trends['highest_expense_month'],
            'lowest_expense_month' => $trends['lowest_expense_month'],
            'month_over_month_change_percent' => $trends['month_over_month_change_percent'],
            'partial_months' => $partialMonths,
            'weekday_pattern_has_data' => $hasWeekdayData,
            'weekday_pattern' => $hasWeekdayData ? $weekdayPattern : [],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $monthly
     */
    private function hasData(array $monthly): bool
    {
        foreach ($monthly as $month) {
            if (($month['income'] ?? 0) > 0 || ($month['expense'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $monthly
     * @return array{key: string, label: string, from: string, to: string}
     */
    private function periodFor(array $monthly, int $months): array
    {
        $firstMonth = $monthly[0]['month'] ?? null;
        $lastMonth = $monthly[count($monthly) - 1]['month'] ?? null;

        if (\is_string($firstMonth) && \is_string($lastMonth)) {
            $from = Carbon::createFromFormat('Y-m-d', $firstMonth.'-01', 'Asia/Jakarta');
            $to = Carbon::createFromFormat('Y-m-d', $lastMonth.'-01', 'Asia/Jakarta')->endOfMonth();
        } else {
            $now = Carbon::now('Asia/Jakarta')->startOfDay();
            $from = $now->copy()->startOfMonth()->subMonthsNoOverflow($months - 1);
            $to = $now->copy()->endOfMonth();
        }

        return [
            'key' => 'last_'.$months.'_months',
            'label' => 'Tren '.$months.' bulan terakhir',
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }
}
