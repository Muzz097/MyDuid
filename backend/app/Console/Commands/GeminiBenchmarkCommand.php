<?php

namespace App\Console\Commands;

use App\Contracts\AiToolExecutor;
use App\Exceptions\AiChatException;
use App\Services\AiDiagnostics;
use App\Services\AiSystemPrompt;
use App\Services\GeminiDiagnostics;
use App\Services\GeminiProvider;
use App\Support\Ai\FinancialTools\FinancialToolRegistry;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

class GeminiBenchmarkCommand extends Command
{
    protected $signature = 'gemini:benchmark
        {--live : Allow sequential requests to the configured Gemini API}
        {--runs=3 : Repetitions for each scenario (maximum 3)}
        {--delay=2 : Seconds to wait between attempts (0-30)}
        {--scenario= : Run only the named scenario}';

    protected $description = 'Benchmark Gemini latency and native function calling without real financial tools.';

    /**
     * @var list<array{
     *     request_bytes: int,
     *     duration_ms: int|null,
     *     http_status: int|null,
     *     error_category: string|null,
     *     curl_error_code: int|null,
     *     tool_declaration_count: int,
     *     native_function_call_count: int,
     *     function_response_count: int,
     *     input_tokens: int|null,
     *     output_tokens: int|null,
     *     thoughts_tokens: int|null,
     *     total_tokens: int|null,
     *     response_id: string|null,
     *     model_version: string|null,
     *     has_text_response: bool
     * }>
     */
    private array $requestMetrics = [];

    private ?int $activeRequest = null;

    public function __construct(
        private readonly FinancialToolRegistry $financialTools,
        private readonly AiSystemPrompt $systemPrompt,
        private readonly AiDiagnostics $aiDiagnostics,
        private readonly GeminiDiagnostics $geminiDiagnostics,
    ) {
        parent::__construct();
    }

    /**
     * @throws JsonException
     */
    public function handle(): int
    {
        if (! $this->option('live')) {
            $this->error('Benchmark memerlukan opt-in eksplisit. Jalankan dengan --live.');

            return self::FAILURE;
        }

        $runs = filter_var($this->option('runs'), FILTER_VALIDATE_INT);
        $delay = filter_var($this->option('delay'), FILTER_VALIDATE_INT);
        if ($runs === false || $runs < 1 || $runs > 3) {
            $this->error('--runs harus berupa bilangan bulat antara 1 dan 3.');

            return self::FAILURE;
        }
        if ($delay === false || $delay < 0 || $delay > 30) {
            $this->error('--delay harus berupa bilangan bulat antara 0 dan 30.');

            return self::FAILURE;
        }

        $apiKey = trim((string) config('ai.gemini.api_key', ''));
        if ($apiKey === '') {
            $this->error('GEMINI_API_KEY belum dikonfigurasi. Tidak ada request yang dikirim.');

            return self::FAILURE;
        }

        $definitions = $this->financialTools->definitions();
        if ($definitions === []) {
            $this->error('Deklarasi financial tools tidak tersedia. Tidak ada request yang dikirim.');

            return self::FAILURE;
        }

        $this->installRequestObserver();
        $scenarios = $this->scenarios();
        $selectedScenario = $this->option('scenario');
        if (is_string($selectedScenario) && $selectedScenario !== '') {
            $scenarios = array_values(array_filter(
                $scenarios,
                fn (array $scenario): bool => $scenario['id'] === $selectedScenario,
            ));

            if ($scenarios === []) {
                $this->error('Nama skenario tidak dikenal. Tidak ada request yang dikirim.');

                return self::FAILURE;
            }
        }

        $attempts = [];
        $totalAttempts = count($scenarios) * $runs;
        $attemptNumber = 0;

        foreach ($scenarios as $scenario) {
            for ($run = 1; $run <= $runs; $run++) {
                $attemptNumber++;
                $attempts[] = $this->runAttempt(
                    $scenario,
                    $definitions,
                    $apiKey,
                    $run,
                );

                if ($delay > 0 && $attemptNumber < $totalAttempts) {
                    sleep($delay);
                }
            }
        }

        $this->writeSummaries($attempts);

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function scenarios(): array
    {
        $minimalSystemPrompt = 'Jawab dalam Bahasa Indonesia dengan satu kalimat singkat.';
        $minimalMessage = [['role' => 'user', 'content' => 'Balas singkat: siap untuk benchmark.']];

        return [
            [
                'id' => 'flash_minimal_prompt',
                'model' => 'gemini-3.8-flash',
                'thinking_level' => 'default',
                'mode' => 'text',
                'system_prompt' => $minimalSystemPrompt,
                'messages' => $minimalMessage,
            ],
            [
                'id' => 'flash_thinking_low',
                'model' => 'gemini-3.8-flash',
                'thinking_level' => 'low',
                'mode' => 'text',
                'system_prompt' => $minimalSystemPrompt,
                'messages' => $minimalMessage,
            ],
            [
                'id' => 'flash_thinking_medium',
                'model' => 'gemini-3.8-flash',
                'thinking_level' => 'medium',
                'mode' => 'text',
                'system_prompt' => $minimalSystemPrompt,
                'messages' => $minimalMessage,
            ],
            [
                'id' => 'flash_lite_minimal_prompt',
                'model' => 'gemini-3.5-flash-lite',
                'thinking_level' => 'default',
                'mode' => 'text',
                'system_prompt' => $minimalSystemPrompt,
                'messages' => $minimalMessage,
            ],
            [
                'id' => 'flash_lite_financial_tools',
                'model' => 'gemini-3.5-flash-lite',
                'thinking_level' => strtolower((string) config('ai.gemini.thinking_level', 'LOW')),
                'mode' => 'tools',
                'system_prompt' => 'Ini uji protokol dengan tool mock, bukan data pengguna. Gunakan get_financial_summary tepat satu kali dengan period current_month, lalu berikan jawaban singkat yang menyebut hasilnya simulasi.',
                'messages' => [[
                    'role' => 'user',
                    'content' => 'Jalankan uji tool ringkasan bulan ini.',
                ]],
            ],
            [
                'id' => 'flash_production_shaped',
                'model' => 'gemini-3.8-flash',
                'thinking_level' => 'default',
                'mode' => 'tools',
                'system_prompt' => $this->systemPrompt->text(),
                'messages' => [
                    ['role' => 'user', 'content' => 'Saya ingin memahami ringkasan keuangan bulan ini.'],
                    ['role' => 'assistant', 'content' => 'Saya dapat mengambil ringkasan melalui tool yang tersedia.'],
                    ['role' => 'user', 'content' => 'Gunakan get_financial_summary untuk current_month jika diperlukan. Hasilnya hanya simulasi benchmark.'],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $scenario
     * @param  list<array{name: string, description: string, parameters: array<string, mixed>}>  $definitions
     * @return array<string, mixed>
     */
    private function runAttempt(array $scenario, array $definitions, string $apiKey, int $run): array
    {
        $this->requestMetrics = [];
        $this->activeRequest = null;
        $startedAt = hrtime(true);
        $providerResult = null;
        $executor = null;

        try {
            if ($scenario['mode'] === 'tools') {
                $executor = new GeminiBenchmarkToolExecutor;
                $thinkingLevel = $scenario['thinking_level'] === 'default'
                    ? null
                    : strtoupper($scenario['thinking_level']);
                $provider = $this->provider($apiKey, $scenario['model'], $thinkingLevel);
                $this->aiDiagnostics->beginChatTurn();
                $providerResult = $provider->replyWithTools(
                    $scenario['system_prompt'],
                    $this->providerMessages($scenario['messages']),
                    $definitions,
                    $executor,
                    maxRounds: 1,
                    maxCalls: 1,
                );
            } else {
                $this->sendTextRequest($apiKey, $scenario);
            }
        } catch (AiChatException $exception) {
            $this->observeProviderFailure($exception);
        } catch (ConnectionException $exception) {
            $this->observeConnectionFailure($exception);
        }

        $durationMs = $this->geminiDiagnostics->durationMs($startedAt);
        $functionCalling = null;
        if ($scenario['mode'] === 'tools') {
            $nativeCalls = $this->sumMetric('native_function_call_count');
            $functionResponses = $this->sumMetric('function_response_count');
            $executedCalls = $executor?->callCount ?? 0;
            $finalSynthesisReceived = is_string($providerResult?->content)
                && trim($providerResult->content) !== '';

            $functionCalling = [
                'passed' => $nativeCalls === 1
                    && $executedCalls === 1
                    && $functionResponses === 1
                    && $finalSynthesisReceived,
                'native_call_count' => $nativeCalls,
                'mock_executed_call_count' => $executedCalls,
                'function_response_count' => $functionResponses,
                'final_synthesis_received' => $finalSynthesisReceived,
            ];
        }

        $lastRequest = $this->requestMetrics[array_key_last($this->requestMetrics)] ?? null;
        $success = $scenario['mode'] === 'tools'
            ? $functionCalling['passed']
            : ($lastRequest !== null
                && $lastRequest['http_status'] !== null
                && $lastRequest['http_status'] >= 200
                && $lastRequest['http_status'] < 300
                && $lastRequest['has_text_response']);

        $record = [
            'type' => 'attempt',
            'scenario' => $scenario['id'],
            'model' => $scenario['model'],
            'thinking_level' => $scenario['thinking_level'],
            'attempt' => $run,
            'success' => $success,
            'duration_ms' => $durationMs,
            'http_statuses' => array_column($this->requestMetrics, 'http_status'),
            'error_categories' => array_values(array_filter(
                array_column($this->requestMetrics, 'error_category'),
                fn (?string $category): bool => $category !== null,
            )),
            'curl_error_codes' => array_values(array_filter(
                array_column($this->requestMetrics, 'curl_error_code'),
                fn (?int $code): bool => $code !== null,
            )),
            'request_bytes' => array_column($this->requestMetrics, 'request_bytes'),
            'tool_declaration_counts' => array_column($this->requestMetrics, 'tool_declaration_count'),
            'tokens' => [
                'input' => $this->sumMetric('input_tokens'),
                'output' => $this->sumMetric('output_tokens'),
                'thoughts' => $this->sumMetric('thoughts_tokens'),
                'total' => $this->sumMetric('total_tokens'),
            ],
            'response_ids' => array_values(array_filter(array_column($this->requestMetrics, 'response_id'))),
            'model_versions' => array_values(array_filter(array_column($this->requestMetrics, 'model_version'))),
            'requests' => $this->requestMetrics,
        ];

        if ($functionCalling !== null) {
            $record['function_calling'] = $functionCalling;
        }

        $this->writeJson($record);

        return $record;
    }

    /**
     * @param  array<string, mixed>  $scenario
     */
    private function sendTextRequest(string $apiKey, array $scenario): void
    {
        $model = $scenario['model'];
        $contents = array_map(fn (array $message) => [
            'role' => $message['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => $message['content']]],
        ], $scenario['messages']);

        $generationConfig = [
            'maxOutputTokens' => max(1, (int) config('ai.max_output_tokens', 800)),
        ];
        if ($scenario['thinking_level'] !== 'default') {
            $generationConfig['thinkingConfig'] = [
                'thinkingLevel' => strtoupper($scenario['thinking_level']),
            ];
        }

        $this->post($apiKey, $model, [
            'systemInstruction' => [
                'parts' => [['text' => $scenario['system_prompt']]],
            ],
            'contents' => $contents,
            'generationConfig' => $generationConfig,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(string $apiKey, string $model, array $payload): void
    {
        $timeout = max(1, min(
            (int) config('ai.request_timeout', 60),
            max(1, (int) config('ai.chat_timeout', 25) - 2),
        ));
        $connectTimeout = max(1, min((int) config('ai.connect_timeout', 10), $timeout));
        $endpoint = rtrim((string) config(
            'ai.gemini.base_url',
            'https://generativelanguage.googleapis.com/v1beta',
        ), '/').'/models/'.rawurlencode($model).':generateContent';

        Http::withHeaders(['x-goog-api-key' => $apiKey])
            ->acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->post($endpoint, $payload);
    }

    private function provider(string $apiKey, string $model, ?string $thinkingLevel): GeminiProvider
    {
        return new GeminiProvider(
            apiKey: $apiKey,
            model: $model,
            baseUrl: (string) config(
                'ai.gemini.base_url',
                'https://generativelanguage.googleapis.com/v1beta',
            ),
            timeout: (int) config('ai.request_timeout', 60),
            connectTimeout: (int) config('ai.connect_timeout', 10),
            maxOutputTokens: (int) config('ai.max_output_tokens', 800),
            diagnostics: $this->aiDiagnostics,
            chatTimeout: (int) config('ai.chat_timeout', 25),
            thinkingLevel: $thinkingLevel,
        );
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return list<array{role: string, content: string}>
     */
    private function providerMessages(array $messages): array
    {
        return array_map(fn (array $message) => [
            'role' => $message['role'],
            'content' => $message['content'],
        ], $messages);
    }

    private function installRequestObserver(): void
    {
        Http::globalRequestMiddleware(function (RequestInterface $request) {
            $stream = $request->getBody();
            $position = $stream->tell();
            $body = (string) $stream;
            if ($stream->isSeekable()) {
                $stream->seek($position);
            }
            $payload = json_decode($body, true);
            $this->requestMetrics[] = [
                'request_bytes' => strlen($body),
                'duration_ms' => null,
                'http_status' => null,
                'error_category' => null,
                'curl_error_code' => null,
                'tool_declaration_count' => $this->toolDeclarationCount($payload),
                'native_function_call_count' => 0,
                'function_response_count' => $this->functionResponseCount($payload),
                'input_tokens' => null,
                'output_tokens' => null,
                'thoughts_tokens' => null,
                'total_tokens' => null,
                'response_id' => null,
                'model_version' => null,
                'has_text_response' => false,
                'started_at' => hrtime(true),
                'thinking_level' => is_array($payload)
                    ? ($payload['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null)
                    : null,
            ];
            $this->activeRequest = array_key_last($this->requestMetrics);

            return $request;
        });

        Http::globalResponseMiddleware(function (ResponseInterface $response) {
            $stream = $response->getBody();
            $position = $stream->tell();
            $body = (string) $stream;
            if ($stream->isSeekable()) {
                $stream->seek($position);
            }
            $payload = json_decode($body, true);
            $this->observeResponse($response, is_array($payload) ? $payload : []);

            return $response;
        });
    }

    private function observeConnectionFailure(ConnectionException $exception): void
    {
        if ($this->activeRequest === null) {
            return;
        }

        $message = $exception->getMessage();
        preg_match('/curl error (\d+)/i', $message, $matches);
        $curlCode = isset($matches[1]) ? (int) $matches[1] : null;
        $lowerMessage = strtolower($message);
        $category = match (true) {
            $curlCode === 28 || str_contains($lowerMessage, 'timeout') => 'timeout',
            in_array($curlCode, [35, 58, 60, 77], true)
                || str_contains($lowerMessage, 'ssl')
                || str_contains($lowerMessage, 'certificate') => 'ssl_certificate_error',
            $curlCode === 6 || str_contains($lowerMessage, 'could not resolve host') => 'dns_error',
            $curlCode === 7 => 'connection_refused',
            default => 'connection_error',
        };
        $this->finishActiveRequest($category, $curlCode);
    }

    private function observeProviderFailure(AiChatException $exception): void
    {
        if ($this->activeRequest === null) {
            return;
        }

        $category = match ($exception->statusCode()) {
            504 => 'provider_timeout',
            503 => 'connection_error',
            default => 'provider_error',
        };
        $this->finishActiveRequest($category, null);
    }

    private function finishActiveRequest(string $category, ?int $curlCode): void
    {
        $index = $this->activeRequest;
        $this->requestMetrics[$index]['duration_ms'] = $this->geminiDiagnostics
            ->durationMs($this->requestMetrics[$index]['started_at']);
        $this->requestMetrics[$index]['error_category'] = $category;
        $this->requestMetrics[$index]['curl_error_code'] = $curlCode;
        unset(
            $this->requestMetrics[$index]['started_at'],
            $this->requestMetrics[$index]['thinking_level'],
        );
        $this->activeRequest = null;
    }

    private function observeResponse(ResponseInterface $response, array $payload): void
    {
        if ($this->activeRequest === null) {
            return;
        }

        $index = $this->activeRequest;
        $metrics = &$this->requestMetrics[$index];
        $metrics['duration_ms'] = $this->geminiDiagnostics->durationMs($metrics['started_at']);
        $metrics['http_status'] = $response->getStatusCode();
        $metrics['error_category'] = $this->httpErrorCategory(
            $response->getStatusCode(),
            $metrics['thinking_level'],
            $payload,
        );
        $metrics['native_function_call_count'] = $this->nativeFunctionCallCount($payload);
        $metrics['input_tokens'] = $this->tokenCount($payload, 'promptTokenCount');
        $metrics['output_tokens'] = $this->tokenCount($payload, 'candidatesTokenCount');
        $metrics['thoughts_tokens'] = $this->tokenCount($payload, 'thoughtsTokenCount');
        $metrics['total_tokens'] = $this->tokenCount($payload, 'totalTokenCount');
        $metrics['response_id'] = $this->safeIdentifier($payload['responseId'] ?? null);
        $metrics['model_version'] = $this->safeIdentifier($payload['modelVersion'] ?? null);
        $metrics['has_text_response'] = $this->hasTextResponse($payload);
        unset($metrics['started_at'], $metrics['thinking_level']);
        $this->activeRequest = null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function httpErrorCategory(int $status, mixed $thinkingLevel, array $payload): ?string
    {
        if ($status >= 200 && $status < 300) {
            return null;
        }

        $message = strtolower((string) ($payload['error']['message'] ?? ''));

        return match (true) {
            $status === 429 => 'quota_exceeded',
            in_array($status, [401, 403], true) => 'auth_error',
            $status === 404 => 'model_unavailable',
            in_array($status, [408, 504], true) => 'provider_timeout',
            $status === 400 && $thinkingLevel !== null
                && (str_contains($message, 'thinking') || str_contains($message, 'generationconfig')) => 'incompatible_configuration',
            $status === 400 => 'bad_request',
            default => 'provider_error',
        };
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function toolDeclarationCount(?array $payload): int
    {
        $count = 0;
        foreach (($payload['tools'] ?? []) as $tool) {
            if (is_array($tool) && is_array($tool['functionDeclarations'] ?? null)) {
                $count += count($tool['functionDeclarations']);
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function functionResponseCount(?array $payload): int
    {
        $count = 0;
        foreach (($payload['contents'] ?? []) as $content) {
            foreach (($content['parts'] ?? []) as $part) {
                if (is_array($part) && is_array($part['functionResponse'] ?? null)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function nativeFunctionCallCount(array $payload): int
    {
        $count = 0;
        foreach (($payload['candidates'] ?? []) as $candidate) {
            foreach (($candidate['content']['parts'] ?? []) as $part) {
                if (is_array($part) && is_array($part['functionCall'] ?? null)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hasTextResponse(array $payload): bool
    {
        foreach (($payload['candidates'] ?? []) as $candidate) {
            foreach (($candidate['content']['parts'] ?? []) as $part) {
                if (is_array($part)
                    && ($part['thought'] ?? false) !== true
                    && is_string($part['text'] ?? null)
                    && trim($part['text']) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function tokenCount(array $payload, string $key): ?int
    {
        $count = $payload['usageMetadata'][$key] ?? null;

        return is_int($count) ? $count : null;
    }

    private function safeIdentifier(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 200 ? $value : null;
    }

    private function sumMetric(string $key): ?int
    {
        $values = array_filter(
            array_column($this->requestMetrics, $key),
            fn (mixed $value): bool => is_int($value),
        );

        return $values === [] ? null : array_sum($values);
    }

    /**
     * @param  list<array<string, mixed>>  $attempts
     *
     * @throws JsonException
     */
    private function writeSummaries(array $attempts): void
    {
        $groups = [];
        foreach ($attempts as $attempt) {
            $groups[$attempt['scenario']][] = $attempt;
        }

        foreach ($groups as $scenario => $results) {
            $durations = array_column($results, 'duration_ms');
            sort($durations);
            $count = count($durations);
            $middle = intdiv($count, 2);
            $median = $count % 2 === 1
                ? $durations[$middle]
                : (int) round(($durations[$middle - 1] + $durations[$middle]) / 2);

            $this->writeJson([
                'type' => 'summary',
                'scenario' => $scenario,
                'model' => $results[0]['model'],
                'thinking_level' => $results[0]['thinking_level'],
                'attempts' => $count,
                'successful_attempts' => count(array_filter(
                    $results,
                    fn (array $result): bool => $result['success'],
                )),
                'median_duration_ms' => $median,
                'min_duration_ms' => min($durations),
                'max_duration_ms' => max($durations),
            ]);
        }
    }

    /**
     * @throws JsonException
     */
    private function writeJson(array $record): void
    {
        $this->line(json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}

class GeminiBenchmarkToolExecutor implements AiToolExecutor
{
    public int $callCount = 0;

    public function execute(string $name, array $arguments): array
    {
        $this->callCount++;

        return [
            'mock' => true,
            'notice' => 'Synthetic benchmark result. No user or financial data was accessed.',
        ];
    }
}
