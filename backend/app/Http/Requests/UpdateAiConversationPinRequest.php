<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAiConversationPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pinned' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'pinned.required' => 'Status pin wajib diisi.',
            'pinned.boolean' => 'Status pin tidak valid.',
        ];
    }
}
