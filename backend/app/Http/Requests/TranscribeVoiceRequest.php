<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class TranscribeVoiceRequest extends FormRequest
{
    /**
     * Format audio yang didukung OpenAI Audio Transcription API.
     *
     * @var list<string>
     */
    private const SUPPORTED_EXTENSIONS = [
        'flac', 'mp3', 'mp4', 'mpeg', 'mpga', 'm4a', 'ogg', 'wav', 'webm',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'audio' => [
                'required',
                'file',
                'max:25600',
                'extensions:'.implode(',', self::SUPPORTED_EXTENSIONS),
                'mimetypes:audio/flac,audio/x-flac,audio/mpeg,audio/mp3,audio/mp4,audio/m4a,audio/x-m4a,audio/ogg,application/ogg,audio/wav,audio/x-wav,audio/wave,audio/vnd.wave,audio/webm,video/webm,video/mp4,video/mpeg',
            ],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('audio')) {
                return;
            }

            $file = $this->file('audio');

            if (! $file instanceof UploadedFile) {
                return;
            }

            $extension = strtolower($file->getClientOriginalExtension());
            $path = $file->getRealPath();

            if ($path === false || ! $this->hasSupportedAudioSignature($path, $extension)) {
                $validator->errors()->add(
                    'audio',
                    'Isi file tidak sesuai dengan format audio yang didukung.',
                );
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'audio.required' => 'File audio wajib disertakan.',
            'audio.file' => 'Upload harus berupa file audio.',
            'audio.max' => 'Ukuran file audio maksimal 25 MB.',
            'audio.extensions' => 'Format audio yang didukung: FLAC, MP3, MP4, MPEG, MPGA, M4A, OGG, WAV, dan WebM.',
            'audio.mimetypes' => 'Format audio yang didukung: FLAC, MP3, MP4, MPEG, MPGA, M4A, OGG, WAV, dan WebM.',
        ];
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'File audio tidak valid.',
            'errors' => $validator->errors(),
        ], 422));
    }

    private function hasSupportedAudioSignature(string $path, string $extension): bool
    {
        $handle = @fopen($path, 'rb');

        if (! is_resource($handle)) {
            return false;
        }

        $header = fread($handle, 12);
        fclose($handle);

        if (! is_string($header) || strlen($header) < 4) {
            return false;
        }

        return match ($extension) {
            'flac' => str_starts_with($header, 'fLaC'),
            'ogg' => str_starts_with($header, 'OggS'),
            'wav' => strlen($header) >= 12
                && substr($header, 0, 4) === 'RIFF'
                && substr($header, 8, 4) === 'WAVE',
            'webm' => str_starts_with($header, "\x1A\x45\xDF\xA3"),
            'mp4', 'm4a' => strlen($header) >= 8 && substr($header, 4, 4) === 'ftyp',
            'mp3', 'mpga', 'mpeg' => $this->looksLikeMpegAudio($header),
            default => false,
        };
    }

    private function looksLikeMpegAudio(string $header): bool
    {
        if (str_starts_with($header, 'ID3')) {
            return true;
        }

        // MPEG audio frame sync: 11 bit pertama bernilai 1.
        return strlen($header) >= 2
            && ord($header[0]) === 0xFF
            && (ord($header[1]) & 0xE0) === 0xE0;
    }
}
