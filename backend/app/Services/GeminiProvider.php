<?php

namespace App\Services;

use App\Contracts\AiToolCallingProvider;
use App\Contracts\AiToolExecutor;
use App\Exceptions\AiChatException;
use App\Exceptions\FinancialToolException;
use App\Support\Ai\AiChatResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiProvider implements AiToolCallingProvider
{
    private const SERVICE_NAME = 'ai_chat';

    /**
     * Properti skema yang didukung Gemini Function Calling. Skema dari
     * FinancialToolRegistry adalah JSON Schema; field di luar daftar ini
     * (misalnya additionalProperties) tidak dikirim ke Gemini dan tetap
     * divalidasi ketat oleh registry di backend.
     *
     * @var list<string>
     */
    private const GEMINI_SCHEMA_KEYS = [
        'type',
        'format',
        'title',
        'description',
        'nullable',
        'enum',
        'items',
        'minItems',
        'maxItems',
        'properties',
        'required',
        'minProperties',
        'maxProperties',
        'minimum',
        'maximum',
        'minLength',
        'maxLength',
        'pattern',
        'example',
        'anyOf',
        'propertyOrdering',
        'default',
    ];

    /**
     * Instruksi terakhir saat batas tool calling tercapai agar model
     * menyusun jawaban dari hasil yang sudah tersedia.
     */
    private const FINAL_ANSWER_INSTRUCTION = 'Batas pemanggilan tool sudah tercapai. Susun jawaban akhir sekarang hanya berdasarkan hasil tool yang sudah kamu terima. Jangan memanggil tool lagi dan jangan mengarang angka atau data.';

    /**
     * Waktu cadangan (detik) setelah batas eksekusi PHP, disisakan untuk
     * menyimpan jawaban asisten dan menyusun respons HTTP. Tanpa cadangan ini,
     * PHP dapat mematikan request tepat sebelum respons terkirim.
     */
    private const EXECUTION_SAFETY_MARGIN_SECONDS = 2;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl,
        private readonly int $timeout,
        private readonly int $connectTimeout,
        private readonly int $maxOutputTokens,
        private readonly AiDiagnostics $diagnostics,
        private readonly int $chatTimeout = 25,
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

        $result = $this->request([
            'systemInstruction' => [
                'parts' => [
                    ['text' => $systemPrompt],
                ],
            ],
            'contents' => $this->textContents($messages),
            'generationConfig' => [
                'maxOutputTokens' => max(1, $this->maxOutputTokens),
            ],
        ], $this->executionDeadline());

        $content = $this->extractContent($result['payload']);
        if ($content === '') {
            throw $this->invalidProviderResponse(
                trim($this->model),
                $result['status'],
                $result['duration_ms'],
                $result['request_id'],
            );
        }

        return new AiChatResult(
            content: $content,
            provider: $this->name(),
            model: trim($this->model),
            usage: $this->extractUsage($result['payload']),
        );
    }

    public function replyWithTools(
        string $systemPrompt,
        array $messages,
        array $toolDefinitions,
        AiToolExecutor $executor,
        int $maxRounds,
        int $maxCalls,
    ): AiChatResult {
        $this->assertConfigured();

        $model = trim($this->model);
        $maxRounds = max(1, $maxRounds);
        $maxCalls = max(1, $maxCalls);

        $functionDeclarations = $this->functionDeclarations($toolDefinitions);
        $contents = $this->textContents($messages);
        // Satu batas waktu untuk seluruh giliran, termasuk semua putaran tool.
        $deadline = $this->executionDeadline();
        $usage = [];
        $rounds = 0;
        $calls = 0;
        $forceFinalAnswer = false;

        while (true) {
            $body = [
                'systemInstruction' => [
                    'parts' => [
                        ['text' => $systemPrompt],
                    ],
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'maxOutputTokens' => max(1, $this->maxOutputTokens),
                ],
            ];

            // Pada instruksi final, tool sengaja tidak ditawarkan agar model
            // tidak dapat memanggil tool lagi setelah batas tercapai.
            if ($functionDeclarations !== [] && ! $forceFinalAnswer) {
                $body['tools'] = [['functionDeclarations' => $functionDeclarations]];
            }

            $result = $this->request($body, $deadline);
            $payload = $result['payload'];
            $usage = $this->mergeUsage($usage, $this->extractUsage($payload));

            $parts = $this->candidateParts($payload);
            if ($parts === []) {
                throw $this->invalidProviderResponse($model, $result['status'], $result['duration_ms'], $result['request_id']);
            }

            $functionCalls = [];
            foreach ($parts as $part) {
                if (\is_array($part['functionCall'] ?? null)) {
                    $functionCalls[] = $part['functionCall'];
                }
            }

            if ($functionCalls === []) {
                $content = $this->textFromParts($parts);
                if ($content === '') {
                    throw $this->invalidProviderResponse($model, $result['status'], $result['duration_ms'], $result['request_id']);
                }

                return new AiChatResult(
                    content: $content,
                    provider: $this->name(),
                    model: $model,
                    usage: $usage,
                );
            }

            if ($forceFinalAnswer) {
                // Model tetap memanggil tool padahal tool sudah tidak ditawarkan.
                throw $this->invalidProviderResponse($model, $result['status'], $result['duration_ms'], $result['request_id']);
            }

            // Protokol Gemini: model turn yang memuat functionCall harus
            // diekspor kembali apa adanya sebelum functionResponse dikirim.
            $contents[] = ['role' => 'model', 'parts' => $parts];

            $parsedCalls = [];
            foreach ($functionCalls as $functionCall) {
                $name = $functionCall['name'] ?? null;
                if (! \is_string($name) || trim($name) === '') {
                    // Tanpa nama, function call tidak dapat dijawab dengan aman.
                    throw $this->invalidProviderResponse($model, $result['status'], $result['duration_ms'], $result['request_id']);
                }

                $id = $functionCall['id'] ?? null;
                $parsedCalls[] = [
                    'name' => trim($name),
                    'args' => $this->parseFunctionArgs($functionCall['args'] ?? null),
                    'id' => \is_string($id) && $id !== '' ? $id : null,
                ];
            }

            $rounds++;
            $limitReached = $rounds > $maxRounds;
            $responseParts = [];

            // Eksekusi berurutan, tidak paralel, agar urutan dan dependensi
            // antar tool tetap terjaga.
            foreach ($parsedCalls as $call) {
                if ($limitReached || $calls >= $maxCalls) {
                    $limitReached = true;
                    $responseParts[] = $this->functionResponsePart($call, [
                        'error' => ['message' => 'Batas pemanggilan tool sudah tercapai. Gunakan hasil tool yang sudah diterima untuk menyusun jawaban.'],
                    ]);

                    continue;
                }

                $calls++;

                if ($call['args'] === null) {
                    $responseParts[] = $this->functionResponsePart($call, [
                        'error' => ['message' => 'Argumen tool tidak valid. Periksa kembali parameter sesuai skema tool yang tersedia.'],
                    ]);

                    continue;
                }

                try {
                    $toolResult = $executor->execute($call['name'], $call['args']);
                    $responseParts[] = $this->functionResponsePart($call, ['result' => $toolResult]);
                } catch (FinancialToolException $exception) {
                    // Pesan dan errors dari FinancialToolException sudah berbahasa
                    // Indonesia dan tidak memuat detail internal.
                    $responseParts[] = $this->functionResponsePart($call, $this->toolErrorPayload($exception));
                } catch (\Throwable $exception) {
                    Log::error('AI financial tool execution failed.', [
                        'service' => self::SERVICE_NAME,
                        'provider' => $this->name(),
                        'model' => $model,
                        'tool' => $call['name'],
                        'exception' => $exception::class,
                        'error_category' => 'tool_execution_failed',
                        'request_id' => $result['request_id'],
                    ]);

                    $responseParts[] = $this->functionResponsePart($call, [
                        'error' => ['message' => 'Tool keuangan gagal dijalankan. Silakan sampaikan bahwa data belum dapat diambil.'],
                    ]);
                }
            }

            $contents[] = ['role' => 'user', 'parts' => $responseParts];

            if ($limitReached) {
                $contents[] = ['role' => 'user', 'parts' => [['text' => self::FINAL_ANSWER_INSTRUCTION]]];
                $forceFinalAnswer = true;
            }
        }
    }

    /**
     * Kirim satu request generateContent dan kembalikan payload valid
     * beserta metadata logging yang aman (tanpa body dan tanpa API key).
     *
     * @param  array<string, mixed>  $body
     * @param  float|null  $deadline  Batas waktu absolut (epoch detik pecahan)
     *                                untuk seluruh giliran chat; null bila PHP
     *                                tidak memberi batas eksekusi.
     * @return array{payload: array<string, mixed>, status: int, duration_ms: int, request_id: string}
     *
     * @throws AiChatException
     */
    private function request(array $body, ?float $deadline = null): array
    {
        $requestId = $this->diagnostics->correlationId();
        $startedAt = hrtime(true);
        $model = trim($this->model);
        $endpoint = rtrim($this->baseUrl, '/').'/models/'.rawurlencode($model).':generateContent';

        $timeout = max(1, $this->timeout);
        $connectTimeout = max(1, $this->connectTimeout);

        if ($deadline !== null) {
            $remainingSeconds = $deadline - microtime(true);

            // Batas eksekusi PHP hampir habis: berhenti sekarang dengan respons
            // terkendali, bukan menunggu PHP mematikan request (fatal HTTP 500).
            if ($remainingSeconds <= self::EXECUTION_SAFETY_MARGIN_SECONDS) {
                Log::warning('AI chat execution budget exhausted.', [
                    'service' => self::SERVICE_NAME,
                    'provider' => $this->name(),
                    'model' => $model,
                    'error_category' => 'execution_budget_exhausted',
                    'duration_ms' => $this->diagnostics->durationMs($startedAt),
                    'request_id' => $requestId,
                ]);

                throw new AiChatException(
                    'Layanan i-AI tidak merespons tepat waktu. Silakan coba lagi.',
                    504,
                );
            }

            $timeout = min(
                $timeout,
                max(1, (int) floor($remainingSeconds - self::EXECUTION_SAFETY_MARGIN_SECONDS)),
            );
            $connectTimeout = min($connectTimeout, $timeout);
        }

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => trim($this->apiKey),
            ])
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->connectTimeout($connectTimeout)
                ->post($endpoint, $body);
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

        return [
            'payload' => $payload,
            'status' => $response->status(),
            'duration_ms' => $durationMs,
            'request_id' => $requestId,
        ];
    }

    /**
     * Batas eksekusi PHP dalam detik untuk request berjalan; nol berarti
     * tanpa batas (misalnya pada SAPI CLI).
     */
    protected function executionTimeLimit(): int
    {
        return (int) ini_get('max_execution_time');
    }

    /**
     * Batas waktu absolut (epoch detik pecahan) untuk satu giliran chat,
     * dihitung sejak request HTTP masuk sehingga waktu bootstrap, autentikasi,
     * penyimpanan pesan, dan seluruh putaran function calling ikut terhitung.
     */
    protected function executionDeadline(): ?float
    {
        $limit = $this->executionTimeLimit();
        $requestStartedAt = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
        $startedAt = \is_float($requestStartedAt) ? $requestStartedAt : microtime(true);
        $chatBudget = max(1, $this->chatTimeout);

        if ($limit <= 0) {
            return $startedAt + $chatBudget;
        }

        return $startedAt + min($limit, $chatBudget);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @return list<array{role: string, parts: list<array{text: string}>}>
     */
    private function textContents(array $messages): array
    {
        return array_map(
            fn (array $message) => [
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [
                    ['text' => $message['content']],
                ],
            ],
            $messages,
        );
    }

    /**
     * Terjemahkan definisi tool provider-agnostic ke Gemini functionDeclarations.
     *
     * @param  list<array{name: string, description: string, parameters: array<string, mixed>}>  $toolDefinitions
     * @return list<array<string, mixed>>
     */
    private function functionDeclarations(array $toolDefinitions): array
    {
        $declarations = [];

        foreach ($toolDefinitions as $definition) {
            $name = \is_array($definition) ? ($definition['name'] ?? null) : null;
            if (! \is_string($name) || trim($name) === '') {
                continue;
            }

            $description = $definition['description'] ?? null;
            $parameters = $definition['parameters'] ?? null;

            $declarations[] = [
                'name' => trim($name),
                'description' => \is_string($description) && $description !== ''
                    ? $description
                    : 'Financial tool MyDuid.',
                'parameters' => $this->geminiSchema(\is_array($parameters) ? $parameters : []),
            ];
        }

        return $declarations;
    }

    /**
     * Terjemahkan JSON schema ke subset Schema yang didukung Gemini.
     * Field di luar whitelist (misalnya additionalProperties) dibuang;
     * validasi ketat tetap dilakukan oleh FinancialToolRegistry.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function geminiSchema(array $schema): array
    {
        $translated = [];

        foreach (self::GEMINI_SCHEMA_KEYS as $key) {
            if (! \array_key_exists($key, $schema)) {
                continue;
            }

            $value = $schema[$key];

            if ($key === 'properties' && \is_array($value)) {
                $value = array_map(
                    fn ($subSchema) => \is_array($subSchema) ? $this->geminiSchema($subSchema) : [],
                    $value,
                );
            } elseif ($key === 'items' && \is_array($value)) {
                $value = $this->geminiSchema($value);
            } elseif ($key === 'anyOf' && \is_array($value)) {
                $value = array_map(
                    fn ($subSchema) => \is_array($subSchema) ? $this->geminiSchema($subSchema) : [],
                    $value,
                );
            }

            $translated[$key] = $value;
        }

        return $translated;
    }

    /**
     * Ambil parts dari kandidat pertama yang valid.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function candidateParts(array $payload): array
    {
        $candidates = $payload['candidates'] ?? null;
        if (! \is_array($candidates)) {
            return [];
        }

        foreach ($candidates as $candidate) {
            $content = \is_array($candidate) ? ($candidate['content'] ?? null) : null;
            $parts = \is_array($content) ? ($content['parts'] ?? null) : null;
            if (! \is_array($parts)) {
                continue;
            }

            $valid = array_values(array_filter($parts, 'is_array'));
            if ($valid !== []) {
                return $valid;
            }
        }

        return [];
    }

    /**
     * Gabungkan teks final dari sebuah bagian parts, tanpa bagian thought.
     *
     * @param  list<array<string, mixed>>  $parts
     */
    private function textFromParts(array $parts): string
    {
        $text = [];

        foreach ($parts as $part) {
            if (($part['thought'] ?? false) !== true && \is_string($part['text'] ?? null)) {
                $text[] = $part['text'];
            }
        }

        return trim(implode("\n", $text));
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
            $content = \is_array($candidate) ? ($candidate['content'] ?? null) : null;
            $parts = \is_array($content) ? ($content['parts'] ?? null) : null;
            if (! \is_array($parts)) {
                continue;
            }

            $text = $this->textFromParts(array_values(array_filter($parts, 'is_array')));
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * Terima args sebagai object JSON atau string JSON; null bila malformed.
     *
     * @return array<string, mixed>|null
     */
    private function parseFunctionArgs(mixed $args): ?array
    {
        if (\is_array($args)) {
            return $args;
        }

        if (\is_string($args)) {
            $trimmed = trim($args);
            if ($trimmed === '') {
                return [];
            }

            $decoded = json_decode($trimmed, true);
            if (\is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @param  array{name: string, args: array<string, mixed>|null, id: string|null}  $call
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function functionResponsePart(array $call, array $response): array
    {
        $functionResponse = [
            'name' => $call['name'],
            'response' => $response,
        ];

        if ($call['id'] !== null) {
            $functionResponse['id'] = $call['id'];
        }

        return ['functionResponse' => $functionResponse];
    }

    /**
     * @return array<string, mixed>
     */
    private function toolErrorPayload(FinancialToolException $exception): array
    {
        $error = ['message' => $exception->getMessage()];

        if ($exception->errors() !== []) {
            $error['fields'] = $exception->errors();
        }

        return ['error' => $error];
    }

    /**
     * @param  array<string, int|float>  $accumulated
     * @param  array<string, int|float>  $current
     * @return array<string, int|float>
     */
    private function mergeUsage(array $accumulated, array $current): array
    {
        foreach ($current as $key => $value) {
            $accumulated[$key] = ($accumulated[$key] ?? 0) + $value;
        }

        return $accumulated;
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
