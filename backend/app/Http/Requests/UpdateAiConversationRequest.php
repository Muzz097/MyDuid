<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAiConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('title'))) {
            $this->merge(['title' => trim($this->input('title'))]);
        }
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul percakapan wajib diisi.',
            'title.string' => 'Judul percakapan harus berupa teks.',
            'title.max' => 'Judul percakapan maksimal 120 karakter.',
        ];
    }
}
