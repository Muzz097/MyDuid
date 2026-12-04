<?php

namespace App\Services;

use App\Contracts\AiProvider;
use App\Exceptions\AiChatException;
use App\Support\Ai\AiChatResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAiProvider implements AiProvider
{
    private const SERVICE_NAME = 'ai_chat';

    public function __construct(
        private readonly string $configuredProvider,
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
        return 'openai';
    }

    public function assertConfigured(): void
    {
        if (strtolower(trim($this->configuredProvider)) !== $this->name()) {
            throw new AiChatException(
                "Provider AI '{$this->configuredProvider}' belum didukung. Administrator perlu memeriksa AI_PROVIDER.",
                503,
            );
        }

        if (trim($this->apiKey) === '') {
            throw new AiChatException(
                'Layanan i-AI belum dikonfigurasi. Administrator perlu mengatur OPENAI_API_KEY.',
                503,
            );
        }

        if (trim($this->model) === '') {
            throw new AiChatException(
                'Model i-AI belum dikonfigurasi. Administrator perlu mengatur AI_MODEL.',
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
        $endpoint = rtrim($this->baseUrl, '/').'/responses';

        try {
            $response = Http::withToken(trim($this->apiKey))
                ->acceptJson()
                ->timeout(max(1, $this->timeout))
                ->connectTimeout(max(1, $this->connectTimeout))
                ->post($endpoint, [
                    'model' => $model,
                    'instructions' => $systemPrompt,
                    'input' => array_map(
                        fn (array $message) => [
                            'role' => $message['role'],
                            'content' => $message['content'],
                        ],
                        $messages,
                    ),
                    'max_output_tokens' => max(1, $this->maxOutputTokens),
                    'store' => false,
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
        if (! is_array($payload)) {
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
        if (isset($payload['output_text']) && is_string($payload['output_text'])) {
            return trim($payload['output_text']);
        }

        $parts = [];

        foreach (($payload['output'] ?? []) as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'message') {
                continue;
            }

            foreach (($item['content'] ?? []) as $content) {
                if (is_array($content)
                    && ($content['type'] ?? null) === 'output_text'
                    && is_string($content['text'] ?? null)) {
                    $parts[] = $content['text'];
                }
            }
        }

        return trim(implode("\n", $parts));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, int>
     */
    private function extractUsage(array $payload): array
    {
        $raw = $payload['usage'] ?? null;
        if (! is_array($raw)) {
            return [];
        }

        $usage = [];
        foreach (['input_tokens', 'output_tokens', 'total_tokens'] as $key) {
            if (is_int($raw[$key] ?? null)) {
                $usage[$key] = $raw[$key];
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

        if (in_array($status, [400, 404], true)) {
            return new AiChatException(
                'Model i-AI tidak tersedia atau tidak valid. Administrator perlu memeriksa AI_MODEL.',
                502,
            );
        }

        if (in_array($status, [401, 403], true)) {
            return new AiChatException(
                'Konfigurasi atau akses penyedia AI tidak valid. Administrator perlu memeriksa OPENAI_API_KEY.',
                503,
            );
        }

        if (in_array($status, [408, 504], true)) {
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
