<?php

namespace App\Services;

use App\Contracts\AiProvider;
use App\Exceptions\AiChatException;
use App\Support\Ai\AiChatResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiProvider implements AiProvider
{
    private const SERVICE_NAME = 'ai_chat';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly int $connectTimeout,
        private readonly int $maxOutputTokens,
        private readonly AiDiagnostics $diagnostics,
    ) {}

    public function name(): string
    {
        return 'gemini';
    }

    public function assertConfigured(): void
    {
        if (trim($this->apiKey) === '') {
            throw new AiChatException(
                'Layanan i-AI belum dikonfigurasi. Administrator perlu mengatur GEMINI_API_KEY.',
                503,
            );
        }

        if (trim($this->model) === '') {
            throw new AiChatException(
                'Model i-AI belum dikonfigurasi. Administrator perlu mengatur GEMINI_MODEL.',
                503,
            );
        }
    }

    public function reply(string $systemPrompt, array $messages): AiChatResult
    {
        $this->assertConfigured();

        $requestId = $this->diagnostics->correlationId();
        $startedAt = hrtime(true);
        $model = trim($this->model);
        $endpoint = rtrim($this->baseUrl, '/').'/models/'.rawurlencode($model).':generateContent';

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => trim($this->apiKey),
            ])
                ->acceptJson()
                ->asJson()
                ->timeout(max(1, $this->timeout))
                ->connectTimeout(max(1, $this->connectTimeout))
                ->post($endpoint, [
                    'systemInstruction' => [
                        'parts' => [
                            ['text' => $systemPrompt],
                        ],
                    ],
                    'contents' => array_map(
                        fn (array $message) => [
                            'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                            'parts' => [
                                ['text' => $message['content']],
                            ],
                        ],
                        $messages,
                    ),
                    'generationConfig' => [
                        'maxOutputTokens' => max(1, $this->maxOutputTokens),
                    ],
                ]);
        } catch (ConnectionException $exception) {
            $classification = $this->diagnostics->classifyConnectionException($exception);
            Log::warning('AI chat provider connection failed.', array_merge([
                'service' => self::SERVICE_NAME,
                'provider' => $this->name(),
                'model' => $model,
                'exception' => $exception::class,
                'duration_ms' => $this->diagnostics->durationMs($startedAt),
                'request_id' => $requestId,
            ], $classification));

            if ($classification['error_category'] === 'timeout') {
                throw new AiChatException(
                    'Layanan i-AI tidak merespons tepat waktu. Silakan coba lagi.',
                    504,
                );
            }

            throw new AiChatException(
                'Layanan i-AI tidak dapat dihubungi. Silakan coba lagi.',
                503,
            );
        } catch (\Throwable $exception) {
            Log::error('AI chat request failed unexpectedly.', [
                'service' => self::SERVICE_NAME,
                'provider' => $this->name(),
                'model' => $model,
                'exception' => $exception::class,
                'error_category' => 'unexpected_error',
                'duration_ms' => $this->diagnostics->durationMs($startedAt),
                'request_id' => $requestId,
            ]);

            throw new AiChatException(
                'Layanan i-AI gagal memproses pesan. Silakan coba lagi.',
                502,
            );
        }

        $durationMs = $this->diagnostics->durationMs($startedAt);

        if ($response->failed()) {
            throw $this->providerError($response, $model, $durationMs, $requestId);
        }

        $payload = $response->json();
        if (! \is_array($payload)) {
            throw $this->invalidProviderResponse($model, $response->status(), $durationMs, $requestId);
        }

        $content = $this->extractContent($payload);
        if ($content === '') {
            throw $this->invalidProviderResponse($model, $response->status(), $durationMs, $requestId);
        }

        return new AiChatResult(
            content: $content,
            provider: $this->name(),
            model: $model,
            usage: $this->extractUsage($payload),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractContent(array $payload): string
    {
        $candidates = $payload['candidates'] ?? null;
        if (! \is_array($candidates)) {
            return '';
        }

        foreach ($candidates as $candidate) {
            $candidateContent = \is_array($candidate) ? ($candidate['content'] ?? null) : null;
            $parts = \is_array($candidateContent) ? ($candidateContent['parts'] ?? null) : null;
            if (! \is_array($parts)) {
                continue;
            }

            $text = [];
            foreach ($parts as $part) {
                if (\is_array($part)
                    && ($part['thought'] ?? false) !== true
                    && \is_string($part['text'] ?? null)) {
                    $text[] = $part['text'];
                }
            }

            $content = trim(implode("\n", $text));
            if ($content !== '') {
                return $content;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, int>
     */
    private function extractUsage(array $payload): array
    {
        $raw = $payload['usageMetadata'] ?? null;
        if (! \is_array($raw)) {
            return [];
        }

        $usage = [];
        foreach ([
            'promptTokenCount' => 'input_tokens',
            'candidatesTokenCount' => 'output_tokens',
            'totalTokenCount' => 'total_tokens',
        ] as $source => $target) {
            if (\is_int($raw[$source] ?? null)) {
                $usage[$target] = $raw[$source];
            }
        }

        return $usage;
    }

    private function providerError(Response $response, string $model, int $durationMs, string $requestId): AiChatException
    {
        $status = $response->status();
        Log::warning('AI chat provider returned an error.', [
            'service' => self::SERVICE_NAME,
            'provider' => $this->name(),
            'model' => $model,
            'http_status' => $status,
            'error_category' => $this->diagnostics->classifyHttpStatus($status),
            'duration_ms' => $durationMs,
            'request_id' => $requestId,
        ]);

        if ($status === 429) {
            return new AiChatException(
                'Layanan i-AI sedang sibuk. Silakan coba lagi beberapa saat lagi.',
                503,
            );
        }

        if (\in_array($status, [400, 404], true)) {
            return new AiChatException(
                'Model i-AI tidak tersedia atau tidak valid. Administrator perlu memeriksa GEMINI_MODEL.',
                502,
            );
        }

        if (\in_array($status, [401, 403], true)) {
            return new AiChatException(
                'Konfigurasi atau akses penyedia AI tidak valid. Administrator perlu memeriksa GEMINI_API_KEY dan izin project.',
                503,
            );
        }

        if (\in_array($status, [408, 504], true)) {
            return new AiChatException(
                'Layanan i-AI tidak merespons tepat waktu. Silakan coba lagi.',
                504,
            );
        }

        return new AiChatException(
            'Layanan i-AI sedang bermasalah. Silakan coba lagi.',
            502,
        );
    }

    private function invalidProviderResponse(string $model, int $status, int $durationMs, string $requestId): AiChatException
    {
        Log::warning('AI chat provider returned an invalid response.', [
            'service' => self::SERVICE_NAME,
            'provider' => $this->name(),
            'model' => $model,
            'http_status' => $status,
            'error_category' => 'invalid_response',
            'duration_ms' => $durationMs,
            'request_id' => $requestId,
        ]);

        return new AiChatException(
            'Respons layanan i-AI tidak valid. Silakan coba lagi.',
            502,
        );
    }
}
