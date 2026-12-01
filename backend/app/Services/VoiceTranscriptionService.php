<?php

namespace App\Services;

use App\Exceptions\TranscriptionException;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class VoiceTranscriptionService
{
    private const API_BASE_URL = 'https://generativelanguage.googleapis.com';

    private const TEMP_DIRECTORY = 'tmp/voice-transcriptions';

    private const TEMP_DISK = 'local';

    /**
     * @return array{text: string, language: string|null, duration_seconds: null, model: string}
     */
    public function transcribe(UploadedFile $file, User $user): array
    {
        $apiKey = trim((string) config('services.gemini.api_key'));

        if ($apiKey === '') {
            throw new TranscriptionException(
                'Layanan transkripsi belum dikonfigurasi. Hubungi administrator.',
                503,
            );
        }

        $model = trim((string) config('services.gemini.transcription.model', 'gemini-3.5-transcribe')) ?: 'gemini-3.5-transcribe';
        $language = trim((string) config('services.gemini.transcription.language', 'id-ID')) ?: 'id-ID';
        $timeout = max(1, (int) config('services.gemini.transcription.timeout', 90));
        $connectTimeout = max(1, (int) config('services.gemini.transcription.connect_timeout', 10));
        $filename = Str::uuid()->toString();
        $path = null;
        $remoteFileName = null;
        $operation = 'audio upload';

        try {
            $path = Storage::disk(self::TEMP_DISK)->putFileAs(self::TEMP_DIRECTORY, $file, $filename);

            if (! is_string($path) || $path === '') {
                throw new TranscriptionException(
                    'File audio tidak dapat diproses. Silakan unggah ulang.',
                    500,
                );
            }

            $audio = Storage::disk(self::TEMP_DISK)->get($path);
            if (! is_string($audio) || $audio === '') {
                throw new TranscriptionException(
                    'File audio tidak dapat dibaca. Silakan unggah ulang.',
                    500,
                );
            }

            $mimeType = $this->resolveMimeType($file);
            $uploadUrl = $this->startUpload(
                $apiKey,
                strlen($audio),
                $mimeType,
                $timeout,
                $connectTimeout,
                $model,
            );

            $operation = 'audio transfer';
            $uploadResponse = Http::withHeaders([
                'Content-Length' => (string) strlen($audio),
                'X-Goog-Upload-Offset' => '0',
                'X-Goog-Upload-Command' => 'upload, finalize',
            ])
                ->acceptJson()
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->withBody($audio, $mimeType)
                ->post($uploadUrl);

            $this->throwProviderError($uploadResponse, $operation, $model);

            $remoteFile = $uploadResponse->json('file');
            if (! is_array($remoteFile)
                || ! is_string($remoteFile['name'] ?? null)
                || ! is_string($remoteFile['uri'] ?? null)
                || ! preg_match('/^files\/[a-zA-Z0-9-]+$/', $remoteFile['name'])) {
                throw $this->invalidProviderResponse($operation, $model);
            }

            $remoteFileName = $remoteFile['name'];
            $this->waitUntilFileIsActive(
                $apiKey,
                $remoteFileName,
                is_string($remoteFile['state'] ?? null) ? $remoteFile['state'] : '',
                $timeout,
                $connectTimeout,
                $model,
            );

            $operation = 'transcription';
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->post(self::API_BASE_URL.'/v1beta/interactions', [
                    'model' => 'models/'.$model,
                    'input' => [
                        [
                            'type' => 'file',
                            'file_uri' => $remoteFile['uri'],
                        ],
                    ],
                    'generation_config' => [
                        'transcription_config' => [
                            'language_codes' => [$language],
                            'custom_vocabulary' => $this->customVocabulary($user),
                        ],
                    ],
                ]);

            $this->throwProviderError($response, $operation, $model);

            $text = $this->transcriptionText($response);
            if ($text === null) {
                throw $this->invalidProviderResponse($operation, $model);
            }

            if ($text === '') {
                throw new TranscriptionException(
                    'Tidak ada ucapan yang terdeteksi dalam rekaman.',
                    422,
                );
            }

            return [
                'text' => $text,
                'language' => $language !== '' ? $language : null,
                'duration_seconds' => null,
                'model' => $model,
            ];
        } catch (TranscriptionException $exception) {
            throw $exception;
        } catch (ConnectionException $exception) {
            throw $this->connectionException($exception, $operation, $model);
        } catch (Throwable $exception) {
            Log::error('Gemini voice transcription failed unexpectedly.', [
                'operation' => $operation,
                'model' => $model,
                'exception' => $exception::class,
            ]);

            throw new TranscriptionException(
                'Layanan transkripsi gagal memproses audio. Silakan coba lagi.',
                502,
            );
        } finally {
            if (is_string($remoteFileName)) {
                $this->deleteRemoteFile($apiKey, $remoteFileName, $timeout, $connectTimeout);
            }

            if (is_string($path) && $path !== '') {
                Storage::disk(self::TEMP_DISK)->delete($path);
            }
        }
    }

    private function startUpload(
        string $apiKey,
        int $size,
        string $mimeType,
        int $timeout,
        int $connectTimeout,
        string $model,
    ): string {
        $response = Http::withHeaders([
            'x-goog-api-key' => $apiKey,
            'X-Goog-Upload-Protocol' => 'resumable',
            'X-Goog-Upload-Command' => 'start',
            'X-Goog-Upload-Header-Content-Length' => (string) $size,
            'X-Goog-Upload-Header-Content-Type' => $mimeType,
        ])
            ->acceptJson()
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->post(self::API_BASE_URL.'/upload/v1beta/files', [
                'file' => ['display_name' => 'voice-'.Str::uuid()->toString()],
            ]);

        $this->throwProviderError($response, 'audio upload initialization', $model);

        $uploadUrl = $response->header('x-goog-upload-url');
        if (! is_string($uploadUrl) || ! str_starts_with($uploadUrl, 'https://')) {
            throw $this->invalidProviderResponse('audio upload initialization', $model);
        }

        return $uploadUrl;
    }

    private function waitUntilFileIsActive(
        string $apiKey,
        string $fileName,
        string $state,
        int $timeout,
        int $connectTimeout,
        string $model,
    ): void {
        for ($attempt = 0; $state === 'PROCESSING' && $attempt < 4; $attempt++) {
            usleep(250000);

            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->get(self::API_BASE_URL.'/v1beta/'.$fileName);

            $this->throwProviderError($response, 'audio file status', $model);
            $state = (string) $response->json('state');
        }

        if ($state !== 'ACTIVE') {
            Log::warning('Gemini audio file was not ready for transcription.', [
                'operation' => 'audio file status',
                'model' => $model,
                'state' => in_array($state, ['PROCESSING', 'FAILED'], true) ? $state : 'invalid',
            ]);

            throw new TranscriptionException(
                'File audio belum siap diproses. Silakan coba lagi.',
                502,
            );
        }
    }

    /**
     * @return list<string>
     */
    private function customVocabulary(User $user): array
    {
        $names = array_merge(
            $user->wallets()->where('is_active', true)->orderBy('name')->pluck('name')->all(),
            $user->categories()->where('is_active', true)->orderBy('name')->pluck('name')->all(),
        );
        $vocabulary = [];
        $seen = [];
        $length = 0;

        foreach ($names as $name) {
            $term = trim((string) $name);
            $normalized = mb_strtolower($term);
            $nextLength = mb_strlen($term) + ($vocabulary === [] ? 0 : 2);

            if ($term === '' || isset($seen[$normalized]) || count($vocabulary) >= 100 || $length + $nextLength > 400) {
                continue;
            }

            $vocabulary[] = $term;
            $seen[$normalized] = true;
            $length += $nextLength;
        }

        return $vocabulary;
    }

    private function transcriptionText(Response $response): ?string
    {
        $text = $response->json('output_text');
        if (is_string($text)) {
            return trim($text);
        }

        $outputs = $response->json('outputs');
        if (! is_array($outputs)) {
            return null;
        }

        foreach ($outputs as $output) {
            if (is_array($output) && ($output['type'] ?? null) === 'text' && is_string($output['text'] ?? null)) {
                return trim($output['text']);
            }
        }

        return null;
    }

    private function throwProviderError(Response $response, string $operation, string $model): void
    {
        if (! $response->failed()) {
            return;
        }

        $status = $response->status();
        Log::warning('Gemini voice transcription provider returned an error.', [
            'operation' => $operation,
            'model' => $model,
            'http_status' => $status,
        ]);

        if ($status === 429) {
            throw new TranscriptionException(
                'Kuota layanan Gemini tercapai. Administrator dapat memeriksa kuota project.',
                503,
            );
        }

        if ($operation === 'transcription' && in_array($status, [400, 404], true)) {
            throw new TranscriptionException(
                'Model Gemini tidak tersedia atau tidak valid. Administrator perlu memeriksa ID model dan akses project.',
                502,
            );
        }

        if (in_array($status, [401, 403], true)) {
            throw new TranscriptionException(
                'Konfigurasi atau akses Gemini tidak valid. Administrator perlu memeriksa GEMINI_API_KEY dan izin project.',
                503,
            );
        }

        if (in_array($status, [408, 504], true)) {
            throw new TranscriptionException(
                'Layanan transkripsi tidak merespons tepat waktu. Silakan coba lagi.',
                504,
            );
        }

        throw new TranscriptionException(
            'Layanan transkripsi gagal memproses audio. Silakan coba lagi.',
            502,
        );
    }

    private function connectionException(
        ConnectionException $exception,
        string $operation,
        string $model,
    ): TranscriptionException {
        Log::warning('Gemini voice transcription connection failed.', [
            'operation' => $operation,
            'model' => $model,
            'exception' => $exception::class,
        ]);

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

    private function invalidProviderResponse(string $operation, string $model): TranscriptionException
    {
        Log::warning('Gemini voice transcription provider returned an invalid response.', [
            'operation' => $operation,
            'model' => $model,
        ]);

        return new TranscriptionException(
            'Respons layanan transkripsi tidak valid. Silakan coba lagi.',
            502,
        );
    }

    private function deleteRemoteFile(string $apiKey, string $fileName, int $timeout, int $connectTimeout): void
    {
        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->delete(self::API_BASE_URL.'/v1beta/'.$fileName);

            if ($response->failed()) {
                Log::warning('Gemini temporary audio file could not be deleted.', [
                    'http_status' => $response->status(),
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('Gemini temporary audio file cleanup failed.', [
                'exception' => $exception::class,
            ]);
        }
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
