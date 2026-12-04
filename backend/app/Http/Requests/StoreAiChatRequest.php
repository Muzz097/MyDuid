<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAiChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:4000'],
            'client_message_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('content'))) {
            $this->merge(['content' => trim($this->input('content'))]);
        }

        if (is_string($this->input('client_message_id'))) {
            $this->merge(['client_message_id' => trim($this->input('client_message_id'))]);
        }
    }

    public function messages(): array
    {
        return [
            'content.required' => 'Pesan wajib diisi.',
            'content.string' => 'Pesan harus berupa teks.',
            'content.max' => 'Pesan maksimal 4000 karakter.',
            'client_message_id.string' => 'ID pesan tidak valid.',
            'client_message_id.max' => 'ID pesan maksimal 100 karakter.',
            'client_message_id.regex' => 'ID pesan mengandung karakter yang tidak diizinkan.',
        ];
    }
}
