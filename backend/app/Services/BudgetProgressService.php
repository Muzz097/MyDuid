<?php

namespace App\Services;

use App\Models\Budget;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BudgetProgressService
{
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
