<?php

namespace App\Services;

use App\Models\Budget;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BudgetProgressService
{
    public const WARNING_PERCENT = 80;

    /**
     * Integer usage percentage of a budget limit (floored, matching BudgetResource).
     */
    public static function percent(int $spent, int $limit): int
    {
        if ($limit <= 0) {
            return 0;
        }

        return intdiv($spent * 100, $limit);
    }

    /**
     * Budget status with the same thresholds used by the budget API:
     * healthy below 80%, warning from 80% up to the limit, over above the limit.
     */
    public static function status(int $spent, int $limit): string
    {
        if ($limit <= 0) {
            return 'over';
        }

        if ($spent * 100 < $limit * self::WARNING_PERCENT) {
            return 'healthy';
        }

        return $spent <= $limit ? 'warning' : 'over';
    }

    /**
     * @param  Collection<int, Budget>  $budgets
     * @return array<int, int> budget_id => spent
     */
    public function forBudgets(Collection $budgets): array
    {
        $result = [];

        foreach ($budgets as $b) {
            $start = Carbon::create((int) $b->year, (int) $b->month, 1);
            $range = [
                $start->toDateString(),
                $start->copy()->endOfMonth()->toDateString(),
            ];

            $base = DB::table('transactions')
                ->where('transactions.user_id', $b->user_id)
                ->where('transactions.type', 'expense')
                ->whereNull('transactions.deleted_at')
                ->whereBetween('transactions.transaction_date', $range);

            if ($b->wallet_id !== null) {
                $base->where('transactions.wallet_id', $b->wallet_id);
            }

            if ($b->category_id === null) {
                // Overall or wallet-only budget: the parent transaction amount
                // is the single cash movement, so allocations must not be added.
                $result[$b->id] = (int) $base->sum('transactions.amount');

                continue;
            }

            $normal = (clone $base)
                ->where('transactions.category_id', $b->category_id)
                ->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('transaction_allocations')
                        ->whereColumn('transaction_allocations.transaction_id', 'transactions.id');
                })
                ->sum('transactions.amount');

            $split = DB::table('transaction_allocations')
                ->join('transactions', 'transactions.id', '=', 'transaction_allocations.transaction_id')
                ->where('transactions.user_id', $b->user_id)
                ->where('transactions.type', 'expense')
                ->whereNull('transactions.deleted_at')
                ->whereBetween('transactions.transaction_date', $range)
                ->where('transaction_allocations.category_id', $b->category_id);

            if ($b->wallet_id !== null) {
                $split->where('transactions.wallet_id', $b->wallet_id);
            }

            $result[$b->id] = (int) $normal + (int) $split->sum('transaction_allocations.amount');
        }

        return $result;
    }
}
