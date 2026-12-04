<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAiConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:10000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['title', 'message'] as $key) {
            if (is_string($this->input($key))) {
                $merge[$key] = trim($this->input($key));
            }
        }

        $this->merge($merge);
    }

    public function messages(): array
    {
        return [
            'title.string' => 'Judul percakapan harus berupa teks.',
            'title.max' => 'Judul percakapan maksimal 120 karakter.',
            'message.string' => 'Pesan harus berupa teks.',
            'message.max' => 'Pesan maksimal 10000 karakter.',
        ];
    }
}
