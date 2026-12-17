<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSmartActionDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxDate = Carbon::now('Asia/Jakarta')->addDay()->toDateString();

        return [
            'type' => ['sometimes', 'required', Rule::in(['income', 'expense'])],
            'amount' => ['sometimes', 'required', 'integer', 'min:1', 'max:9000000000000'],
            'transaction_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:'.$maxDate],
            'category_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'wallet_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'Jenis transaksi tidak valid.',
            'amount.integer' => 'Nominal harus bilangan bulat Rupiah.',
            'amount.min' => 'Nominal harus lebih dari 0.',
            'amount.max' => 'Nominal terlalu besar.',
            'transaction_date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'transaction_date.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'category_id.integer' => 'Kategori tidak valid.',
            'wallet_id.integer' => 'Dompet tidak valid.',
            'notes.string' => 'Catatan harus berupa teks.',
            'notes.max' => 'Catatan maksimal 500 karakter.',
        ];
    }
}
