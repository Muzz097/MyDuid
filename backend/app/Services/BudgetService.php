<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\User;

class BudgetService
{
    /**
     * Buat anggaran baru untuk pengguna.
     *
     * @param  array{category_id: int|null, wallet_id: int|null, year: int, month: int, limit_amount: int}  $data
     */
    public function create(User $user, array $data): Budget
    {
        /** @var Budget $budget */
        $budget = $user->budgets()->create([
            'category_id' => $data['category_id'] ?? null,
            'wallet_id' => $data['wallet_id'] ?? null,
            'year' => (int) $data['year'],
            'month' => (int) $data['month'],
            'limit_amount' => (int) $data['limit_amount'],
        ]);

        return $budget;
    }

    /**
     * Perbarui batas anggaran existing. Hanya limit_amount yang diubah.
     *
     * @param  array{limit_amount?: int}  $data
     */
    public function update(Budget $budget, array $data): Budget
    {
        if (array_key_exists('limit_amount', $data)) {
            $budget->update([
                'limit_amount' => (int) $data['limit_amount'],
            ]);
        }

        return $budget->refresh();
    }
}
