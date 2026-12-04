<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAiMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:10000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('content'))) {
            $this->merge(['content' => trim($this->input('content'))]);
        }
    }

    public function messages(): array
    {
        return [
            'content.required' => 'Pesan wajib diisi.',
            'content.string' => 'Pesan harus berupa teks.',
            'content.max' => 'Pesan maksimal 10000 karakter.',
        ];
    }
}
