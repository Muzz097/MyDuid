<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletGoal;

class WalletGoalService
{
    public function __construct(private readonly BalanceService $balances) {}

    /**
     * Buat goal tabungan baru untuk dompet Tabungan milik pengguna.
     * starting_amount dihitung dari saldo aktual dompet saat pembuatan/konfirmasi.
     *
     * @param  array{name: string, target_amount: int, deadline?: string|null}  $data
     */
    public function create(User $user, Wallet $wallet, array $data): WalletGoal
    {
        /** @var WalletGoal $goal */
        $goal = $user->walletGoals()->create([
            'wallet_id' => $wallet->id,
            'name' => $data['name'],
            'target_amount' => (int) $data['target_amount'],
            'starting_amount' => $this->balances->forWallet($wallet),
            'deadline' => $data['deadline'] ?? null,
        ]);

        return $goal;
    }

    /**
     * Perbarui goal tabungan existing. Hanya field yang diizinkan (name,
     * target_amount, deadline) yang diubah; starting_amount tetap.
     *
     * @param  array{name?: string, target_amount?: int, deadline?: string|null}  $data
     */
    public function update(WalletGoal $goal, array $data): WalletGoal
    {
        $allowed = [];

        if (array_key_exists('name', $data)) {
            $allowed['name'] = $data['name'];
        }

        if (array_key_exists('target_amount', $data)) {
            $allowed['target_amount'] = (int) $data['target_amount'];
        }

        if (array_key_exists('deadline', $data)) {
            $allowed['deadline'] = $data['deadline'];
        }

        if ($allowed !== []) {
            $goal->update($allowed);
        }

        return $goal->refresh();
    }
}
