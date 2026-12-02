<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateTransactionRequest extends StoreTransactionRequest
{
    public function rules(): array
    {
        return collect(parent::rules())
            ->map(fn (array $rules) => array_merge(['sometimes'], $rules))
            ->all();
    }

    public function after(): array
    {
        return [function (Validator $v) {
            $transaction = $this->user()->transactions()->findOrFail($this->route('transaction'));
            $this->validateConsistency($v, $transaction);
        }];
    }
}
