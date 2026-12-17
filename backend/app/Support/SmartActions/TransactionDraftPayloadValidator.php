<?php

namespace App\Support\SmartActions;

use App\Http\Requests\StoreTransactionRequest;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/**
 * Memvalidasi payload draft transaksi dengan aturan kanonik yang sama seperti
 * endpoint transaksi. Kepemilikan dan status aktif dompet/kategori selalu
 * diperiksa ulang terhadap pengguna yang sedang terautentikasi.
 */
class TransactionDraftPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{type: string, amount: int, transaction_date: string, category_id: int, wallet_id: int, notes: string|null}
     */
    public function validate(array $payload, User $user): array
    {
        $keys = ['wallet_id', 'category_id', 'type', 'amount', 'transaction_date', 'notes'];
        $rules = array_intersect_key(StoreTransactionRequest::baseRules($user), array_flip($keys));

        $validator = Validator::make($payload, $rules, StoreTransactionRequest::baseMessages());

        $validator->after(function ($validator) use ($payload, $user): void {
            if ($validator->errors()->hasAny(['category_id', 'type'])) {
                return;
            }

            $category = $user->categories()->find($payload['category_id'] ?? null);

            if ($category !== null && $category->type !== ($payload['type'] ?? null)) {
                $validator->errors()->add('category_id', 'Jenis kategori tidak sesuai dengan jenis transaksi.');
            }
        });

        $validated = $validator->validate();
        $notes = $validated['notes'] ?? null;

        return [
            'type' => $validated['type'],
            'amount' => (int) $validated['amount'],
            'transaction_date' => $validated['transaction_date'],
            'category_id' => (int) $validated['category_id'],
            'wallet_id' => (int) $validated['wallet_id'],
            'notes' => is_string($notes) && trim($notes) !== '' ? trim($notes) : null,
        ];
    }
}
