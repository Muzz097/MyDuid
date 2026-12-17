<?php

namespace App\Services;

use App\Exceptions\FinancialToolException;
use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Read-only spending simulation engine.
 *
 * The engine answers "what would happen if I bought this?" without creating a
 * transaction, changing a wallet balance, or changing a budget. It reuses the
 * authoritative balance and budget progress services instead of recalculating
 * those financial facts.
 *
 * All amounts are integer whole Rupiah. The purchase date is only used to pick
 * the budget month; the balance snapshot is always the current recorded
 * balance because the application does not store historical balance snapshots.
 */
class SpendingSimulationService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const MAX_AMOUNT = 9000000000000;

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
        private readonly BalanceService $balances,
        private readonly BudgetProgressService $budgetProgress,
    ) {}

    /**
     * Simulate one planned expense for the authenticated user.
     *
     * The returned structure intentionally exposes labels instead of internal
     * category, wallet, or budget IDs. Optional inputs are never guessed: when
     * a category or wallet is omitted, the related budget/wallet analysis is
     * reported as unavailable instead of being inferred.
     *
     * @return array<string, mixed>
     *
     * @throws FinancialToolException
     */
    public function simulate(
        User $user,
        int $amount,
        ?int $categoryId = null,
        ?int $walletId = null,
        ?string $purchaseDate = null,
        ?string $description = null,
    ): array {
        if ($amount < 1 || $amount > self::MAX_AMOUNT) {
            throw new FinancialToolException(
                'Nominal simulasi tidak valid.',
                ['amount' => ['Nominal harus bilangan bulat Rupiah antara 1 dan '.number_format(self::MAX_AMOUNT, 0, ',', '.').'.']],
            );
        }

        $date = $this->resolveDate($purchaseDate);
        $category = $this->resolveCategory($user, $categoryId);
        $wallet = $this->resolveWallet($user, $walletId);

        $wallets = $user->wallets()->get();
        $balanceMap = $this->balances->forWallets($wallets);
        $totalBefore = (int) array_sum($balanceMap);
        $walletBefore = $wallet === null ? null : (int) ($balanceMap[$wallet->id] ?? 0);

        $totalAfter = $totalBefore - $amount;
        $walletAfter = $walletBefore === null ? null : $walletBefore - $amount;
        $totalCovers = $totalAfter >= 0;
        $walletCovers = $walletAfter === null ? null : $walletAfter >= 0;

        $budgetImpact = $this->budgetImpact($user, $amount, $category, $wallet, $date);
        $assessment = $this->assessment($wallet, $walletCovers, $totalCovers, $budgetImpact);

        $riskIndicators = $this->riskIndicators(
            $wallet,
            $walletCovers,
            $totalCovers,
            $budgetImpact,
        );

        $monthLabel = $this->monthLabel($date);
        $period = [
            'key' => 'purchase_month',
            'label' => 'Bulan rencana pembelian ('.$monthLabel.')',
            'from' => $date->copy()->startOfMonth()->toDateString(),
            'to' => $date->copy()->endOfMonth()->toDateString(),
            'timezone' => self::TIMEZONE,
        ];

        $summary = $this->summary(
            $amount,
            $assessment,
            $wallet,
            $walletBefore,
            $walletAfter,
            $totalBefore,
            $totalAfter,
            $budgetImpact,
            $date,
            $category,
        );

        return [
            'simulation' => true,
            'generated_at' => Carbon::now(self::TIMEZONE)->toIso8601String(),
            'timezone' => self::TIMEZONE,
            'currency' => 'IDR',
            'has_data' => true,
            'assessment' => $assessment,
            'summary' => $summary,
            'input' => [
                'amount' => $amount,
                'description' => $description,
                'purchase_date' => $date->toDateString(),
                'purchase_month' => $date->format('Y-m'),
                'category' => $category?->name,
                'wallet' => $wallet?->name,
            ],
            'period' => $period,
            'balance_impact' => [
                'total_before' => $totalBefore,
                'total_after_estimate' => $totalAfter,
                'total_covers_purchase' => $totalCovers,
                'wallet' => $wallet === null ? null : [
                    'name' => $wallet->name,
                    'before' => $walletBefore,
                    'after_estimate' => $walletAfter,
                    'covers_purchase' => $walletCovers,
                ],
            ],
            'budget_impact' => $budgetImpact,
            'risk_indicators' => $riskIndicators,
            'data_quality' => $this->dataQuality($category, $wallet, $budgetImpact, $wallets, $date),
        ];
    }

    /**
     * @throws FinancialToolException
     */
    private function resolveDate(?string $purchaseDate): Carbon
    {
        if ($purchaseDate === null) {
            return Carbon::now(self::TIMEZONE)->startOfDay();
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $purchaseDate, self::TIMEZONE);
        } catch (Throwable) {
            throw new FinancialToolException(
                'Tanggal rencana pembelian tidak valid.',
                ['purchase_date' => ['Format tanggal harus YYYY-MM-DD.']],
            );
        }

        if ($date->format('Y-m-d') !== $purchaseDate) {
            throw new FinancialToolException(
                'Tanggal rencana pembelian tidak valid.',
                ['purchase_date' => ['Tanggal rencana pembelian tidak valid.']],
            );
        }

        return $date->startOfDay();
    }

    /**
     * @throws FinancialToolException
     */
    private function resolveCategory(User $user, ?int $categoryId): ?Category
    {
        if ($categoryId === null) {
            return null;
        }

        $category = $user->categories()
            ->whereKey($categoryId)
            ->where('is_active', true)
            ->first();

        if ($category === null || $category->type !== 'expense') {
            throw new FinancialToolException(
                'Kategori simulasi tidak valid.',
                ['category_id' => ['Kategori tidak valid, tidak aktif, bukan milik Anda, atau bukan kategori pengeluaran.']],
            );
        }

        return $category;
    }

    /**
     * @throws FinancialToolException
     */
    private function resolveWallet(User $user, ?int $walletId): ?Wallet
    {
        if ($walletId === null) {
            return null;
        }

        $wallet = $user->wallets()
            ->whereKey($walletId)
            ->where('is_active', true)
            ->first();

        if ($wallet === null) {
            throw new FinancialToolException(
                'Dompet simulasi tidak valid.',
                ['wallet_id' => ['Dompet tidak valid, tidak aktif, atau bukan milik Anda.']],
            );
        }

        return $wallet;
    }

    /**
     * Evaluate every budget that genuinely applies to the selected scope.
     *
     * A category-only budget applies whenever the category matches. A
     * wallet-only budget applies whenever the wallet matches. A combined
     * budget only applies when both the category and the wallet are known.
     *
     * @return array<string, mixed>
     */
    private function budgetImpact(
        User $user,
        int $amount,
        ?Category $category,
        ?Wallet $wallet,
        Carbon $date,
    ): array {
        $period = [
            'year' => (int) $date->year,
            'month' => (int) $date->month,
            'from' => $date->copy()->startOfMonth()->toDateString(),
            'to' => $date->copy()->endOfMonth()->toDateString(),
            'timezone' => self::TIMEZONE,
        ];

        $budgets = $user->budgets()
            ->with(['category:id,name', 'wallet:id,name'])
            ->where('year', $period['year'])
            ->where('month', $period['month'])
            ->get();

        $applicable = $budgets->filter(
            fn (Budget $budget) => $this->budgetApplies($budget, $category?->id, $wallet?->id)
        )->values();

        if ($applicable->isEmpty()) {
            return [
                'has_data' => false,
                'reason' => $this->budgetUnavailableReason($budgets, $category, $wallet),
                'period' => $period,
                'budgets' => [],
                'will_exceed' => null,
            ];
        }

        $spent = $this->budgetProgress->forBudgets($applicable);
        $rows = [];

        foreach ($applicable as $budget) {
            $limit = (int) $budget->limit_amount;
            $spentBefore = (int) ($spent[$budget->id] ?? 0);
            $spentAfter = $spentBefore + $amount;
            $remainingBefore = $limit - $spentBefore;
            $remainingAfter = $limit - $spentAfter;

            $rows[] = [
                'scope' => $this->budgetScope($budget),
                'category' => $budget->category?->name,
                'wallet' => $budget->wallet?->name,
                'limit_amount' => $limit,
                'spent_before' => $spentBefore,
                'remaining_before' => $remainingBefore,
                'percent_before' => BudgetProgressService::percent($spentBefore, $limit),
                'status_before' => BudgetProgressService::status($spentBefore, $limit),
                'spent_after_estimate' => $spentAfter,
                'remaining_after_estimate' => $remainingAfter,
                'percent_after_estimate' => BudgetProgressService::percent($spentAfter, $limit),
                'status_after_estimate' => BudgetProgressService::status($spentAfter, $limit),
                'will_exceed' => $spentAfter > $limit,
            ];
        }

        usort($rows, function (array $a, array $b): int {
            return [
                $b['percent_after_estimate'],
                $a['scope'],
                $a['category'] ?? '',
                $a['wallet'] ?? '',
            ] <=> [
                $a['percent_after_estimate'],
                $b['scope'],
                $b['category'] ?? '',
                $b['wallet'] ?? '',
            ];
        });

        return [
            'has_data' => true,
            'reason' => null,
            'period' => $period,
            'budgets' => $rows,
            'will_exceed' => (bool) array_filter($rows, fn (array $row) => $row['will_exceed'] === true),
        ];
    }

    private function budgetApplies(Budget $budget, ?int $categoryId, ?int $walletId): bool
    {
        $budgetCategoryId = $budget->category_id === null ? null : (int) $budget->category_id;
        $budgetWalletId = $budget->wallet_id === null ? null : (int) $budget->wallet_id;

        if ($budgetCategoryId !== null && $budgetCategoryId !== $categoryId) {
            return false;
        }

        if ($budgetWalletId !== null && $budgetWalletId !== $walletId) {
            return false;
        }

        return $budgetCategoryId !== null || $budgetWalletId !== null;
    }

    private function budgetUnavailableReason(
        Collection $budgets,
        ?Category $category,
        ?Wallet $wallet,
    ): string {
        if ($budgets->isEmpty()) {
            return 'no_budget_for_period';
        }

        if ($category === null || $wallet === null) {
            return 'selection_incomplete_for_budget_scope';
        }

        return 'no_matching_budget';
    }

    private function budgetScope(Budget $budget): string
    {
        if ($budget->category_id !== null && $budget->wallet_id !== null) {
            return 'category_wallet';
        }

        return $budget->category_id !== null ? 'category' : 'wallet';
    }

    /**
     * @param  array<string, mixed>  $budgetImpact
     */
    private function assessment(
        ?Wallet $wallet,
        ?bool $walletCovers,
        bool $totalCovers,
        array $budgetImpact,
    ): string {
        if ($wallet !== null && $walletCovers === false) {
            return 'insufficient_balance';
        }

        if ($wallet === null && ! $totalCovers) {
            return 'insufficient_balance';
        }

        if (($budgetImpact['has_data'] ?? false) !== true) {
            return 'insufficient_data';
        }

        $rows = $budgetImpact['budgets'] ?? [];

        foreach ($rows as $row) {
            if (($row['will_exceed'] ?? false) === true) {
                return 'over_budget';
            }
        }

        foreach ($rows as $row) {
            if (($row['status_after_estimate'] ?? null) === 'warning') {
                return 'budget_warning';
            }
        }

        return 'within_budget';
    }

    /**
     * @param  array<string, mixed>  $budgetImpact
     * @return list<array{key: string, level: string, message: string}>
     */
    private function riskIndicators(
        ?Wallet $wallet,
        ?bool $walletCovers,
        bool $totalCovers,
        array $budgetImpact,
    ): array {
        $indicators = [];

        if ($wallet !== null && $walletCovers === false) {
            $indicators[] = [
                'key' => 'wallet_balance_shortfall',
                'level' => 'high',
                'message' => 'Saldo dompet '.$wallet->name.' diperkirakan tidak cukup untuk pembelian ini.',
            ];
        } elseif ($wallet === null && ! $totalCovers) {
            $indicators[] = [
                'key' => 'total_balance_shortfall',
                'level' => 'high',
                'message' => 'Total saldo seluruh dompet diperkirakan tidak cukup untuk pembelian ini.',
            ];
        }

        if (($budgetImpact['has_data'] ?? false) !== true) {
            $indicators[] = [
                'key' => 'budget_not_assessed',
                'level' => 'unknown',
                'message' => 'Dampak anggaran belum dapat dinilai dari data yang tersedia.',
            ];

            return $indicators;
        }

        foreach ($budgetImpact['budgets'] ?? [] as $row) {
            $label = $this->budgetLabel($row);

            if (($row['will_exceed'] ?? false) === true) {
                $indicators[] = [
                    'key' => 'budget_will_exceed',
                    'level' => 'high',
                    'message' => 'Anggaran '.$label.' diperkirakan akan terlampaui.',
                ];

                continue;
            }

            if (($row['status_after_estimate'] ?? null) === 'warning') {
                $indicators[] = [
                    'key' => 'budget_near_limit',
                    'level' => 'medium',
                    'message' => 'Anggaran '.$label.' diperkirakan mendekati batas.',
                ];
            }
        }

        return $indicators;
    }

    /**
     * @param  array<string, mixed>  $budgetImpact
     */
    private function summary(
        int $amount,
        string $assessment,
        ?Wallet $wallet,
        ?int $walletBefore,
        ?int $walletAfter,
        int $totalBefore,
        int $totalAfter,
        array $budgetImpact,
        Carbon $date,
        ?Category $category,
    ): string {
        $amountText = $this->rupiah($amount);

        if ($assessment === 'insufficient_balance') {
            if ($wallet !== null) {
                return 'Saldo dompet '.$wallet->name.' saat ini '.$this->rupiah((int) $walletBefore)
                    .'. Setelah pembelian '.$amountText.', estimasi saldonya menjadi '.$this->rupiah((int) $walletAfter)
                    .'. Dengan data yang tercatat, saldo dompet ini belum cukup untuk menutup pembelian.';
            }

            return 'Total saldo seluruh dompet saat ini '.$this->rupiah($totalBefore)
                .'. Setelah pembelian '.$amountText.', estimasinya menjadi '.$this->rupiah($totalAfter)
                .'. Dengan data yang tercatat, total saldo belum cukup untuk menutup pembelian.';
        }

        if (($budgetImpact['has_data'] ?? false) !== true) {
            return 'Dampak saldo dapat dihitung, tetapi dampak anggaran belum dapat dinilai karena '
                .$this->budgetUnavailableText((string) ($budgetImpact['reason'] ?? 'no_matching_budget'))
                .'. Pembelian direncanakan pada '.$date->toDateString().'.';
        }

        $rows = $budgetImpact['budgets'] ?? [];
        $primary = $rows[0] ?? null;

        if (! is_array($primary)) {
            return 'Dampak saldo dapat dihitung, tetapi dampak anggaran belum dapat dinilai.';
        }

        $label = $this->budgetLabel($primary);
        $period = $this->monthLabel($date);
        $categoryText = $category === null ? 'pembelian ini' : 'pembelian '.$category->name;

        if ($assessment === 'over_budget') {
            return $categoryText.' sebesar '.$amountText.' pada '.$period
                .' diperkirakan membuat anggaran '.$label.' melewati batas: dari '
                .$this->rupiah((int) $primary['spent_before']).' menjadi '
                .$this->rupiah((int) $primary['spent_after_estimate']).' dari batas '
                .$this->rupiah((int) $primary['limit_amount']).' ('
                .$primary['percent_after_estimate'].'%).';
        }

        if ($assessment === 'budget_warning') {
            return $categoryText.' sebesar '.$amountText.' pada '.$period
                .' diperkirakan membuat anggaran '.$label.' mendekati batas: dari '
                .$this->rupiah((int) $primary['spent_before']).' menjadi '
                .$this->rupiah((int) $primary['spent_after_estimate']).' dari batas '
                .$this->rupiah((int) $primary['limit_amount']).' ('
                .$primary['percent_after_estimate'].'%).';
        }

        return $categoryText.' sebesar '.$amountText.' pada '.$period
            .' diperkirakan masih berada dalam anggaran '.$label.': dari '
            .$this->rupiah((int) $primary['spent_before']).' menjadi '
            .$this->rupiah((int) $primary['spent_after_estimate']).' dari batas '
            .$this->rupiah((int) $primary['limit_amount']).' ('
            .$primary['percent_after_estimate'].'%).';
    }

    /**
     * @param  array<string, mixed>  $budgetImpact
     * @return array{missing: list<string>, assumptions: list<string>, limitations: list<string>}
     */
    private function dataQuality(
        ?Category $category,
        ?Wallet $wallet,
        array $budgetImpact,
        Collection $wallets,
        Carbon $date,
    ): array {
        $missing = [];

        if ($category === null) {
            $missing[] = 'category_not_selected';
        }

        if ($wallet === null) {
            $missing[] = 'wallet_not_selected';
        }

        if (($budgetImpact['has_data'] ?? false) !== true) {
            $missing[] = 'budget_not_available';
        }

        if ($wallets->isEmpty()) {
            $missing[] = 'wallet_data_not_available';
        }

        $assumptions = [
            'current_recorded_balance_is_used_as_the_starting_point',
            'purchase_is_treated_as_one_expense_without_split_allocations',
            'unrecorded_income_and_obligations_are_not_projected',
        ];

        if ($date->toDateString() !== Carbon::now(self::TIMEZONE)->toDateString()) {
            $assumptions[] = 'balance_is_not_a_historical_snapshot_for_the_selected_purchase_date';
        }

        return [
            'missing' => $missing,
            'assumptions' => $assumptions,
            'limitations' => [
                'Simulasi ini tidak membuat transaksi dan tidak mengubah saldo atau anggaran.',
                'Saldo saat ini bukan proyeksi seluruh kewajiban atau pendapatan masa depan.',
                'Pendapatan dan kewajiban yang belum tercatat tidak diperhitungkan.',
                'Analisis anggaran hanya mencakup anggaran yang cocok dengan kategori dan/atau dompet yang dipilih pada bulan rencana.',
                'Hasil simulasi bukan jaminan bahwa pembelian pasti aman secara finansial.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function budgetLabel(array $row): string
    {
        $category = is_string($row['category'] ?? null) ? $row['category'] : null;
        $wallet = is_string($row['wallet'] ?? null) ? $row['wallet'] : null;

        if ($category !== null && $wallet !== null) {
            return 'kategori '.$category.' di dompet '.$wallet;
        }

        if ($category !== null) {
            return 'kategori '.$category;
        }

        if ($wallet !== null) {
            return 'dompet '.$wallet;
        }

        return 'yang dipilih';
    }

    private function budgetUnavailableText(string $reason): string
    {
        return match ($reason) {
            'no_budget_for_period' => 'belum ada anggaran pada bulan rencana',
            'selection_incomplete_for_budget_scope' => 'kategori atau dompet yang akan terkena dampak belum dipilih',
            default => 'tidak ada anggaran yang cocok dengan kategori dan/atau dompet yang dipilih',
        };
    }

    private function monthLabel(Carbon $date): string
    {
        return self::MONTH_NAMES[(int) $date->month].' '.$date->year;
    }

    private function rupiah(int $amount): string
    {
        $sign = $amount < 0 ? '-' : '';

        return $sign.'Rp'.number_format(abs($amount), 0, ',', '.');
    }
}
