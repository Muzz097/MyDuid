<?php

namespace App\Services;

use App\Exceptions\TranscriptionException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class VoiceTranscriptionService
{
    private const TEMP_DIRECTORY = 'tmp/voice-transcriptions';

    private const TEMP_DISK = 'local';

    /**
     * Transkripsi file audio melalui OpenAI.
     *
     * @return array{text: string, language: string|null, duration_seconds: float|null, model: string}
     */
    public function transcribe(UploadedFile $file): array
    {
        $apiKey = trim((string) config('services.openai.api_key'));

        if ($apiKey === '') {
            throw new TranscriptionException(
                'Layanan transkripsi belum dikonfigurasi. Hubungi administrator.',
                503,
            );
        }

        $model = trim((string) config('services.openai.transcription.model', 'gpt-transcribe')) ?: 'gpt-transcribe';
        $language = trim((string) config('services.openai.transcription.language', 'id'));
        $timeout = max(1, (int) config('services.openai.transcription.timeout', 60));
        $connectTimeout = max(1, (int) config('services.openai.transcription.connect_timeout', 10));
        $baseUrl = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');

        $extension = strtolower($file->getClientOriginalExtension()) ?: 'audio';
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = null;

        try {
            $path = Storage::disk(self::TEMP_DISK)->putFileAs(self::TEMP_DIRECTORY, $file, $filename);

            if (! is_string($path) || $path === '') {
                throw new TranscriptionException(
                    'File audio tidak dapat diproses. Silakan unggah ulang.',
                    500,
                );
            }

            $stream = Storage::disk(self::TEMP_DISK)->readStream($path);

            if (! is_resource($stream)) {
                throw new TranscriptionException(
                    'File audio tidak dapat dibaca. Silakan unggah ulang.',
                    500,
                );
            }

            $payload = [
                'model' => $model,
                'response_format' => 'json',
            ];

            if ($language !== '') {
                if (str_starts_with($model, 'gpt-transcribe')) {
                    $payload['languages[]'] = $language;
                } else {
                    $payload['language'] = $language;
                }
            }

            try {
                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->timeout($timeout)
                    ->connectTimeout($connectTimeout)
                    ->attach('file', $stream, $filename, [
                        'Content-Type' => $this->resolveMimeType($file),
                    ])
                    ->post($baseUrl.'/audio/transcriptions', $payload);
            } catch (ConnectionException $exception) {
                throw $this->connectionException($exception);
            } catch (Throwable) {
                throw new TranscriptionException(
                    'Layanan transkripsi gagal memproses audio. Silakan coba lagi.',
                    502,
                );
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (in_array($response->status(), [401, 403], true)) {
                throw new TranscriptionException(
                    'Layanan transkripsi tidak dapat memproses permintaan. Silakan coba lagi nanti.',
                    502,
                );
            }

            if ($response->status() === 429) {
                throw new TranscriptionException(
                    'Layanan transkripsi sedang sibuk. Silakan coba lagi beberapa saat lagi.',
                    503,
                );
            }

            if ($response->failed()) {
                throw new TranscriptionException(
                    'Layanan transkripsi gagal memproses audio. Silakan coba lagi.',
                    502,
                );
            }

            $data = $response->json();

            if (! is_array($data) || ! isset($data['text']) || ! is_string($data['text'])) {
                throw new TranscriptionException(
                    'Respons layanan transkripsi tidak valid. Silakan coba lagi.',
                    502,
                );
            }

            $text = trim($data['text']);

            if ($text === '') {
                throw new TranscriptionException(
                    'Tidak ada ucapan yang terdeteksi dalam rekaman.',
                    422,
                );
            }

            return [
                'text' => $text,
                'language' => $this->detectLanguage($data, $language),
                'duration_seconds' => $this->detectDuration($data),
                'model' => $model,
            ];
        } catch (TranscriptionException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new TranscriptionException(
                'File audio tidak dapat diproses. Silakan unggah ulang.',
                500,
            );
        } finally {
            if (is_string($path) && $path !== '') {
                Storage::disk(self::TEMP_DISK)->delete($path);
            }
        }
    }

    private function connectionException(ConnectionException $exception): TranscriptionException
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'timed out') || str_contains($message, 'timeout') || str_contains($message, 'curl error 28')) {
            return new TranscriptionException(
                'Layanan transkripsi tidak merespons tepat waktu. Silakan coba lagi.',
                504,
            );
        }

        return new TranscriptionException(
            'Layanan transkripsi tidak dapat dihubungi. Silakan coba lagi.',
            503,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function detectLanguage(array $data, string $fallback): ?string
    {
        if (isset($data['languages']) && is_array($data['languages'])) {
            foreach ($data['languages'] as $language) {
                if (is_array($language)
                    && isset($language['code'])
                    && is_string($language['code'])
                    && $language['code'] !== '') {
                    return $language['code'];
                }
            }
        }

        if (isset($data['language']) && is_string($data['language']) && $data['language'] !== '') {
            return $data['language'];
        }

        return $fallback !== '' ? $fallback : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function detectDuration(array $data): ?float
    {
        if (isset($data['duration']) && is_numeric($data['duration'])) {
            return round((float) $data['duration'], 2);
        }

        if (isset($data['usage']['seconds']) && is_numeric($data['usage']['seconds'])) {
            return round((float) $data['usage']['seconds'], 2);
        }

        return null;
    }

    private function resolveMimeType(UploadedFile $file): string
    {
        $mime = $file->getMimeType();

        if (is_string($mime) && $mime !== '') {
            return $mime;
        }

        return match (strtolower($file->getClientOriginalExtension())) {
            'flac' => 'audio/flac',
            'ogg' => 'audio/ogg',
            'wav' => 'audio/wav',
            'webm' => 'audio/webm',
            'mp4', 'm4a' => 'audio/mp4',
            default => 'audio/mpeg',
        };
    }
}
