<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ParseVoiceTranscriptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('transcript'))) {
            $this->merge(['transcript' => trim($this->input('transcript'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'transcript' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'transcript.required' => 'Teks transkrip wajib diisi.',
            'transcript.string' => 'Teks transkrip harus berupa teks.',
            'transcript.max' => 'Teks transkrip maksimal 2.000 karakter.',
        ];
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Teks transkrip tidak valid.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
