<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class ParseReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'image' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:15360',
            ],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('image')) {
                return;
            }

            $file = $this->file('image');
            if (! $file instanceof UploadedFile) {
                return;
            }

            $info = @getimagesize($file->getRealPath());
            if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                $validator->errors()->add('image', 'File bukan gambar yang valid. Pastikan isinya JPEG, PNG, atau WebP.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'Foto struk wajib disertakan.',
            'image.file' => 'Upload harus berupa file gambar.',
            'image.mimes' => 'Format yang didukung: JPG, PNG, dan WebP.',
            'image.max' => 'Ukuran gambar maksimal 15 MB.',
        ];
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Foto struk tidak valid.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
