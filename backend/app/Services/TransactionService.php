<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransactionService
{
    /**
     * Create a canonical transaction together with optional split allocations.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Transaction
    {
        return DB::transaction(function () use ($user, $data) {
            $allocations = $data['allocations'] ?? null;
            unset($data['allocations']);

            $normalizedAllocations = $this->normalizeAllocations($allocations);
            if ($normalizedAllocations !== []) {
                // The parent category mirrors the first allocation so existing
                // consumers that only read transaction.category_id stay usable.
                $data['category_id'] = $normalizedAllocations[0]['category_id'];
            }

            $transaction = $user->transactions()->create($data);

            if ($normalizedAllocations !== []) {
                $transaction->allocations()->createMany(
                    array_map(fn (array $allocation) => $allocation + ['user_id' => $user->id], $normalizedAllocations),
                );
            }

            return $transaction;
        });
    }

    /**
     * Update a transaction and, when provided, replace its split allocations.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Transaction $transaction, array $data): Transaction
    {
        $allocationsProvided = array_key_exists('allocations', $data);
        $allocations = $allocationsProvided ? $data['allocations'] : null;
        unset($data['allocations']);

        return DB::transaction(function () use ($transaction, $data, $allocationsProvided, $allocations) {
            $normalizedAllocations = $this->normalizeAllocations($allocations);

            if ($allocationsProvided) {
                if ($normalizedAllocations !== []) {
                    $data['category_id'] = $normalizedAllocations[0]['category_id'];
                }

                $transaction->allocations()->delete();

                if ($normalizedAllocations !== []) {
                    $transaction->allocations()->createMany(
                        array_map(fn (array $allocation) => $allocation + ['user_id' => $transaction->user_id], $normalizedAllocations),
                    );
                }
            }

            $transaction->update($data);

            return $transaction;
        });
    }

    /**
     * @return array<int, array{category_id: int, amount: int, description: string|null}>
     */
    private function normalizeAllocations(mixed $allocations): array
    {
        if (! is_array($allocations) || $allocations === []) {
            return [];
        }

        return array_map(fn (array $allocation) => [
            'category_id' => (int) $allocation['category_id'],
            'amount' => (int) $allocation['amount'],
            'description' => isset($allocation['description']) && trim((string) $allocation['description']) !== ''
                ? trim((string) $allocation['description'])
                : null,
        ], array_values($allocations));
    }
}
