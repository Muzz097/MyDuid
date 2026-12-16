<?php

use App\Contracts\AiToolExecutor;
use App\Exceptions\AiChatException;
use App\Exceptions\UnknownFinancialToolException;
use App\Services\AiDiagnostics;
use App\Services\GeminiProvider;
use Closure;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

/**
 * Executor palsu untuk menguji protokol function calling Gemini tanpa
 * menyentuh registry atau database.
 */
class GeminiFcTestExecutor implements AiToolExecutor
{
    /** @var list<array{name: string, arguments: array<string, mixed>}> */
    public array $calls = [];

    /**
     * @param  array<string, array<string, mixed>>  $results
     * @param  array<string, Throwable>  $errors
     */
    public function __construct(
        private readonly array $results = [],
        private readonly array $errors = [],
        private readonly ?Closure $afterCall = null,
    ) {}

    public function execute(string $name, array $arguments): array
    {
        $this->calls[] = ['name' => $name, 'arguments' => $arguments];

        if (array_key_exists($name, $this->errors)) {
            throw $this->errors[$name];
        }

        if ($this->afterCall !== null) {
            ($this->afterCall)();
        }

        return $this->results[$name] ?? ['ok' => true];
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->originalRequestStartTime = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
    $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
});

afterEach(function () {
    if ($this->originalRequestStartTime === null) {
        unset($_SERVER['REQUEST_TIME_FLOAT']);
    } else {
        $_SERVER['REQUEST_TIME_FLOAT'] = $this->originalRequestStartTime;
    }
});

function geminiProviderForTest(
    string $apiKey = 'test-gemini-key',
    string $model = 'gemini-test',
    int $timeout = 60,
    int $chatTimeout = 25,
    ?string $thinkingLevel = 'LOW',
): GeminiProvider {
    return new GeminiProvider(
        apiKey: $apiKey,
        model: $model,
        baseUrl: 'https://generativelanguage.googleapis.com/v1beta',
        timeout: $timeout,
        connectTimeout: 10,
        maxOutputTokens: 250,
        diagnostics: new AiDiagnostics,
        chatTimeout: $chatTimeout,
        thinkingLevel: $thinkingLevel,
    );
}

it('sends system instructions and mapped conversation history to Gemini and maps the response', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [
                        ['text' => 'Private reasoning', 'thought' => true],
                        ['text' => 'Jawaban yang'],
                        ['text' => 'benar.'],
                    ],
                    'role' => 'model',
                ],
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 12,
                'candidatesTokenCount' => 8,
                'totalTokenCount' => 20,
            ],
        ]),
    ]);

    $result = geminiProviderForTest()->reply('System prompt MyDuid', [
        ['role' => 'user', 'content' => 'Pertanyaan lama'],
        ['role' => 'assistant', 'content' => 'Jawaban lama'],
        ['role' => 'user', 'content' => 'Pertanyaan baru'],
    ]);

    expect($result->content)->toBe('Jawaban yang'."\n".'benar.')
        ->and($result->provider)->toBe('gemini')
        ->and($result->model)->toBe('gemini-test')
        ->and($result->usage)->toBe([
            'input_tokens' => 12,
            'output_tokens' => 8,
            'total_tokens' => 20,
        ]);

    Http::assertSent(function (ClientRequest $request) {
        $payload = $request->data();

        return $request->method() === 'POST'
            && $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent'
            && $request->hasHeader('x-goog-api-key', 'test-gemini-key')
            && ($payload['systemInstruction'] ?? null) === [
                'parts' => [['text' => 'System prompt MyDuid']],
            ]
            && ($payload['contents'] ?? null) === [
                ['role' => 'user', 'parts' => [['text' => 'Pertanyaan lama']]],
                ['role' => 'model', 'parts' => [['text' => 'Jawaban lama']]],
                ['role' => 'user', 'parts' => [['text' => 'Pertanyaan baru']]],
            ]
            && ($payload['generationConfig']['maxOutputTokens'] ?? null) === 250
            && ($payload['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null) === 'LOW'
            && ! str_contains($request->url(), 'test-gemini-key')
            && ! str_contains($request->body(), 'test-gemini-key');
    });
});

it('rejects a missing API key before making an HTTP request', function () {
    expect(fn () => geminiProviderForTest(apiKey: '')->reply('System', [
        ['role' => 'user', 'content' => 'Halo'],
    ]))->toThrow(AiChatException::class, 'GEMINI_API_KEY');

    Http::assertNothingSent();
});

it('rejects a missing model before making an HTTP request', function () {
    expect(fn () => geminiProviderForTest(model: '')->reply('System', [
        ['role' => 'user', 'content' => 'Halo'],
    ]))->toThrow(AiChatException::class, 'GEMINI_MODEL');

    Http::assertNothingSent();
});

it('maps Gemini HTTP errors to safe application errors', function (int $providerStatus, int $expectedStatus) {
    Http::fake(fn () => Http::response([
        'error' => ['message' => 'provider details must not reach the client'],
    ], $providerStatus));

    $exception = null;
    try {
        geminiProviderForTest()->reply('System', [
            ['role' => 'user', 'content' => 'Halo'],
        ]);
    } catch (AiChatException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(AiChatException::class)
        ->and($exception->statusCode())->toBe($expectedStatus)
        ->and(\str_contains($exception->getMessage(), 'provider details'))->toBeFalse();
})->with([
    'bad request or unavailable model' => [400, 502],
    'unauthenticated' => [401, 503],
    'forbidden' => [403, 503],
    'rate limit or quota exhausted' => [429, 503],
    'provider request timeout' => [408, 504],
    'provider gateway timeout' => [504, 504],
    'provider error' => [500, 502],
    'provider unavailable' => [503, 502],
]);

it('maps a Gemini timeout without retrying the request', function () {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent' => Http::failedConnection(
            'cURL error 28: Operation timed out after 60001 milliseconds',
        ),
    ]);

    $exception = null;
    try {
        geminiProviderForTest()->reply('System', [
            ['role' => 'user', 'content' => 'Halo'],
        ]);
    } catch (AiChatException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(AiChatException::class)
        ->and($exception->statusCode())->toBe(504);

    Http::assertSentCount(1);
});

it('rejects malformed or empty Gemini responses', function (mixed $payload) {
    Http::fake([
        'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent' => Http::response($payload),
    ]);

    expect(fn () => geminiProviderForTest()->reply('System', [
        ['role' => 'user', 'content' => 'Halo'],
    ]))->toThrow(AiChatException::class, 'Respons layanan i-AI tidak valid');
})->with([
    'invalid JSON' => ['not-json'],
    'empty response' => [[]],
    'no candidate' => [['promptFeedback' => ['blockReason' => 'SAFETY']]],
    'empty candidate' => [['candidates' => [['content' => ['parts' => []]]]]],
    'empty text' => [['candidates' => [['content' => ['parts' => [['text' => '   ']]]]]]],
]);

/**
 * Definisi tool provider-agnostic versi kecil untuk menguji terjemahan skema.
 *
 * @return list<array{name: string, description: string, parameters: array<string, mixed>}>
 */
function geminiFcDefinitions(): array
{
    return [
        [
            'name' => 'get_financial_summary',
            'description' => 'Ringkasan keuangan pengguna.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'period' => ['type' => 'string', 'enum' => ['current_month', 'custom'], 'description' => 'Periode.'],
                    'from' => ['type' => 'string', 'format' => 'date', 'description' => 'Tanggal mulai.'],
                ],
                'required' => ['period'],
                'additionalProperties' => false,
            ],
        ],
        [
            'name' => 'get_recent_transactions',
            'description' => 'Transaksi terbaru pengguna.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'period' => ['type' => 'string', 'enum' => ['current_month'], 'description' => 'Periode.'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'description' => 'Jumlah transaksi.'],
                ],
                'required' => ['period'],
                'additionalProperties' => false,
            ],
        ],
    ];
}

/**
 * @param  list<array{name: string, args: mixed, id?: string}>  $calls
 * @return array<string, mixed>
 */
function geminiFcFunctionCallResponse(array $calls): array
{
    return [
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => array_map(fn (array $call) => ['functionCall' => $call], $calls),
            ],
        ]],
        'usageMetadata' => [
            'promptTokenCount' => 10,
            'candidatesTokenCount' => 5,
            'totalTokenCount' => 15,
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function geminiFcTextResponse(string $text): array
{
    return [
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => [['text' => $text]],
            ],
        ]],
        'usageMetadata' => [
            'promptTokenCount' => 20,
            'candidatesTokenCount' => 7,
            'totalTokenCount' => 27,
        ],
    ];
}

/**
 * Fake Gemini yang menyimpan setiap request berurutan. Respons diambil
 * berdasarkan urutan request; respons terakhir dipakai bila daftar habis.
 *
 * @param  list<array<string, mixed>>  $responses
 * @return ArrayObject<int, ClientRequest>
 */
function geminiFcFakeSequence(array $responses): ArrayObject
{
    $captured = new ArrayObject;

    Http::fake(function (ClientRequest $request) use ($captured, $responses) {
        $index = $captured->count();
        $captured->append($request);

        return Http::response($responses[$index] ?? $responses[array_key_last($responses)]);
    });

    return $captured;
}

/**
 * @return list<array<string, mixed>>
 */
function geminiFcFunctionResponses(ClientRequest $request): array
{
    $collected = [];

    foreach (($request->data()['contents'] ?? []) as $content) {
        foreach (($content['parts'] ?? []) as $part) {
            if (is_array($part) && is_array($part['functionResponse'] ?? null)) {
                $collected[] = $part['functionResponse'];
            }
        }
    }

    return $collected;
}

it('sends translated function declarations with the first tool calling request', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        geminiFcTextResponse('Jawaban final.'),
    ]);
    $executor = new GeminiFcTestExecutor(results: ['get_financial_summary' => ['income' => 1000]]);

    $result = geminiProviderForTest()->replyWithTools(
        'System prompt MyDuid',
        [['role' => 'user', 'content' => 'Berapa pengeluaranku?']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    expect($result->content)->toBe('Jawaban final.')
        ->and($requests)->toHaveCount(2);

    $payload = $requests[0]->data();
    $declarations = $payload['tools'][0]['functionDeclarations'];

    expect(array_column($declarations, 'name'))->toBe(['get_financial_summary', 'get_recent_transactions']);

    $summarySchema = $declarations[0]['parameters'];
    expect($summarySchema['type'])->toBe('object')
        ->and($summarySchema['required'])->toBe(['period'])
        ->and($summarySchema['properties']['period']['enum'])->toBe(['current_month', 'custom'])
        ->and($summarySchema['properties']['from']['format'])->toBe('date')
        ->and(array_key_exists('additionalProperties', $summarySchema))->toBeFalse();

    $limitSchema = $declarations[1]['parameters'];
    expect($limitSchema['properties']['limit']['minimum'])->toBe(1)
        ->and($limitSchema['properties']['limit']['maximum'])->toBe(10)
        ->and(array_key_exists('additionalProperties', $limitSchema))->toBeFalse();

    expect($payload['systemInstruction']['parts'][0]['text'])->toBe('System prompt MyDuid')
        ->and($payload['generationConfig']['maxOutputTokens'])->toBe(250)
        ->and($payload['generationConfig']['thinkingConfig'])->toBe(['thinkingLevel' => 'LOW'])
        ->and($requests[0]->hasHeader('x-goog-api-key', 'test-gemini-key'))->toBeTrue()
        ->and(str_contains($requests[0]->body(), 'test-gemini-key'))->toBeFalse();
});

it('executes a function call, sends the function response, and returns the final text', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        geminiFcTextResponse('Pengeluaranmu bulan ini Rp330.000.'),
    ]);
    $executor = new GeminiFcTestExecutor(results: [
        'get_financial_summary' => ['expense' => 330000, 'has_data' => true],
    ]);

    $result = geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    expect($executor->calls)->toHaveCount(1)
        ->and($executor->calls[0]['name'])->toBe('get_financial_summary')
        ->and($executor->calls[0]['arguments'])->toBe(['period' => 'current_month'])
        ->and($result->content)->toBe('Pengeluaranmu bulan ini Rp330.000.')
        ->and($result->usage)->toBe([
            'input_tokens' => 30,
            'output_tokens' => 12,
            'total_tokens' => 42,
        ]);

    $secondPayload = $requests[1]->data();
    $contents = $secondPayload['contents'];

    expect(count($contents))->toBe(3)
        ->and($contents[1])->toBe([
            'role' => 'model',
            'parts' => [[
                'functionCall' => ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
            ]],
        ])
        ->and($contents[2])->toBe([
            'role' => 'user',
            'parts' => [[
                'functionResponse' => [
                    'name' => 'get_financial_summary',
                    'response' => ['result' => ['expense' => 330000, 'has_data' => true]],
                    'id' => 'call-1',
                ],
            ]],
        ])
        ->and(isset($secondPayload['tools']))->toBeTrue();
});

it('sends empty function call arguments back to Gemini as a JSON object', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([
            ['name' => 'get_recent_transactions', 'args' => []],
        ]),
        geminiFcTextResponse('Ini jawaban akhir.'),
    ]);
    $executor = new GeminiFcTestExecutor(results: [
        'get_recent_transactions' => ['transactions' => [], 'has_data' => false],
    ]);

    $result = geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Tampilkan transaksi terbaru']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    expect($executor->calls)->toHaveCount(1)
        ->and($executor->calls[0]['arguments'])->toBe([])
        ->and($result->content)->toBe('Ini jawaban akhir.');

    // Gemini menolak functionCall.args berupa list; objek kosong harus tetap {}.
    $secondBody = json_decode($requests[1]->body(), false, 512, JSON_THROW_ON_ERROR);
    $echoedArgs = $secondBody->contents[1]->parts[0]->functionCall->args;

    expect($echoedArgs)->toBeInstanceOf(stdClass::class)
        ->and(json_encode($echoedArgs))->toBe('{}')
        ->and(str_contains($requests[1]->body(), '"args":[]'))->toBeFalse();
});

it('executes multiple function calls from one response sequentially', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
            ['name' => 'get_recent_transactions', 'args' => ['period' => 'current_month', 'limit' => 3]],
        ]),
        geminiFcTextResponse('Selesai.'),
    ]);
    $executor = new GeminiFcTestExecutor(results: [
        'get_financial_summary' => ['expense' => 1000],
        'get_recent_transactions' => ['transactions' => []],
    ]);

    geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    expect(array_column($executor->calls, 'name'))->toBe(['get_financial_summary', 'get_recent_transactions']);

    $functionResponses = geminiFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(2)
        ->and($functionResponses[0]['name'])->toBe('get_financial_summary')
        ->and($functionResponses[1]['name'])->toBe('get_recent_transactions')
        ->and($functionResponses[1]['response']['result'])->toBe(['transactions' => []]);
});

it('rejects unknown tool names with an error function response', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([['name' => 'delete_all_transactions', 'args' => []]]),
        geminiFcTextResponse('Tool itu tidak tersedia.'),
    ]);
    $executor = new GeminiFcTestExecutor(errors: [
        'delete_all_transactions' => new UnknownFinancialToolException,
    ]);

    $result = geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Hapus semua transaksi']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    $functionResponses = geminiFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['name'])->toBe('delete_all_transactions')
        ->and($functionResponses[0]['response']['error']['message'])->toBe('Tool keuangan tidak dikenal.')
        ->and($result->content)->toBe('Tool itu tidak tersedia.');
});

it('answers with an error function response when arguments are malformed', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([['name' => 'get_financial_summary', 'args' => '{not-json']]),
        geminiFcTextResponse('Argumen tidak valid.'),
    ]);
    $executor = new GeminiFcTestExecutor;

    geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    expect($executor->calls)->toHaveCount(0);

    $functionResponses = geminiFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['response']['error']['message'])->toContain('Argumen tool tidak valid');
});

it('turns unexpected tool failures into a safe error function response', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']]]),
        geminiFcTextResponse('Data belum dapat diambil.'),
    ]);
    $executor = new GeminiFcTestExecutor(errors: [
        'get_financial_summary' => new RuntimeException('secret db detail'),
    ]);

    $result = geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    $functionResponses = geminiFcFunctionResponses($requests[1]);
    expect($functionResponses)->toHaveCount(1)
        ->and($functionResponses[0]['response']['error']['message'])->toBe('Tool keuangan gagal dijalankan. Silakan sampaikan bahwa data belum dapat diambil.')
        ->and(str_contains(json_encode($functionResponses), 'secret db detail'))->toBeFalse()
        ->and($result->content)->toBe('Data belum dapat diambil.');
});

it('fails safely when a function call has no name', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([['args' => ['period' => 'current_month']]]),
    ]);
    $executor = new GeminiFcTestExecutor;

    expect(fn () => geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    ))->toThrow(AiChatException::class, 'Respons layanan i-AI tidak valid');

    expect($executor->calls)->toHaveCount(0);
    expect($requests)->toHaveCount(1);
});

it('maps a Gemini failure after a function response to a safe error', function () {
    $captured = new ArrayObject;
    Http::fake(function (ClientRequest $request) use ($captured) {
        $captured->append($request);

        if ($captured->count() === 1) {
            return Http::response(geminiFcFunctionCallResponse([
                ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
            ]));
        }

        return Http::response(['error' => ['message' => 'internal provider detail']], 500);
    });

    $executor = new GeminiFcTestExecutor(results: ['get_financial_summary' => ['expense' => 1]]);

    $exception = null;
    try {
        geminiProviderForTest()->replyWithTools(
            'System',
            [['role' => 'user', 'content' => 'Halo']],
            geminiFcDefinitions(),
            $executor,
            3,
            5,
        );
    } catch (AiChatException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(AiChatException::class)
        ->and($exception->statusCode())->toBe(502)
        ->and($exception->getMessage())->toBe('Layanan i-AI sedang bermasalah. Silakan coba lagi.')
        ->and(str_contains($exception->getMessage(), 'internal provider detail'))->toBeFalse()
        ->and($captured)->toHaveCount(2);
});

it('stops after the maximum rounds and requests a final answer without tools', function () {
    $call = [['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']]];
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse($call),
        geminiFcFunctionCallResponse($call),
        geminiFcFunctionCallResponse($call),
        geminiFcTextResponse('Jawaban final dari hasil yang sudah ada.'),
    ]);
    $executor = new GeminiFcTestExecutor(results: ['get_financial_summary' => ['expense' => 100]]);

    $result = geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    expect($executor->calls)->toHaveCount(3)
        ->and($requests)->toHaveCount(4)
        ->and($result->content)->toBe('Jawaban final dari hasil yang sudah ada.');

    $finalPayload = $requests[3]->data();
    expect(array_key_exists('tools', $finalPayload))->toBeFalse();

    $lastContent = $finalPayload['contents'][array_key_last($finalPayload['contents'])];
    expect($lastContent['role'])->toBe('user')
        ->and($lastContent['parts'][0]['text'])->toContain('Batas pemanggilan tool');

    $functionResponses = geminiFcFunctionResponses($requests[3]);
    $success = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['result'])));
    $errors = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['error'])));

    expect($success)->toHaveCount(3)
        ->and($errors)->toHaveCount(0);
});

it('stops after the maximum number of tool calls', function () {
    $calls = [
        ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
        ['name' => 'get_recent_transactions', 'args' => ['period' => 'current_month']],
    ];
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse($calls),
        geminiFcTextResponse('Sudah cukup segini.'),
    ]);
    $executor = new GeminiFcTestExecutor(results: [
        'get_financial_summary' => ['expense' => 1000],
        'get_recent_transactions' => ['transactions' => []],
    ]);

    $result = geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        2,
    );

    expect($executor->calls)->toHaveCount(2)
        ->and($requests)->toHaveCount(2)
        ->and($result->content)->toBe('Sudah cukup segini.');

    expect(array_key_exists('tools', $requests[1]->data()))->toBeFalse();

    $functionResponses = geminiFcFunctionResponses($requests[1]);
    $success = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['result'])));
    $errors = array_values(array_filter($functionResponses, fn (array $response) => isset($response['response']['error'])));

    expect($success)->toHaveCount(2)
        ->and($errors)->toHaveCount(0);
});

it('fails safely when the model keeps calling tools after the final instruction', function () {
    $call = [['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']]];
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse($call),
        geminiFcFunctionCallResponse($call),
        geminiFcFunctionCallResponse($call),
    ]);
    $executor = new GeminiFcTestExecutor(results: ['get_financial_summary' => ['expense' => 100]]);

    expect(fn () => geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        1,
        5,
    ))->toThrow(AiChatException::class, 'Respons layanan i-AI tidak valid');

    expect($executor->calls)->toHaveCount(1)
        ->and($requests)->toHaveCount(2);
});

it('fails safely when a tool calling response has no valid candidate', function () {
    geminiFcFakeSequence([
        ['promptFeedback' => ['blockReason' => 'SAFETY']],
    ]);
    $executor = new GeminiFcTestExecutor;

    expect(fn () => geminiProviderForTest()->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Halo']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    ))->toThrow(AiChatException::class, 'Respons layanan i-AI tidak valid');

    expect($executor->calls)->toHaveCount(0);
});

/**
 * Provider dengan batas eksekusi PHP buatan sehingga anggaran waktu giliran
 * chat dapat diuji tanpa mengubah konfigurasi PHP.
 */
class GeminiBudgetTestProvider extends GeminiProvider
{
    public function __construct(
        private readonly int $testExecutionTimeLimit,
        string $apiKey,
        string $model,
        string $baseUrl,
        int $timeout,
        int $connectTimeout,
        int $maxOutputTokens,
        AiDiagnostics $diagnostics,
        int $chatTimeout = 25,
    ) {
        parent::__construct(
            $apiKey,
            $model,
            $baseUrl,
            $timeout,
            $connectTimeout,
            $maxOutputTokens,
            $diagnostics,
            $chatTimeout,
        );
    }

    protected function executionTimeLimit(): int
    {
        return $this->testExecutionTimeLimit;
    }

    public function testExecutionDeadline(): int|float
    {
        return $this->executionDeadline();
    }
}

function geminiBudgetProviderForTest(
    int $executionTimeLimit,
    int $chatTimeout = 25,
    ?AiDiagnostics $diagnostics = null,
): GeminiBudgetTestProvider {
    return new GeminiBudgetTestProvider(
        testExecutionTimeLimit: $executionTimeLimit,
        apiKey: 'test-gemini-key',
        model: 'gemini-test',
        baseUrl: 'https://generativelanguage.googleapis.com/v1beta',
        timeout: 60,
        connectTimeout: 10,
        maxOutputTokens: 250,
        diagnostics: $diagnostics ?? new AiDiagnostics,
        chatTimeout: $chatTimeout,
    );
}

it('starts a new monotonic deadline for each chat turn and respects the PHP limit', function () {
    $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true) - 3600;
    $diagnostics = new AiDiagnostics;

    $diagnostics->beginChatTurn();
    $startedAt = $diagnostics->chatTurnStartedAt();
    $deadline = geminiBudgetProviderForTest(0, 25, $diagnostics)->testExecutionDeadline();
    $remainingSeconds = ($deadline - hrtime(true)) / 1_000_000_000;

    expect($remainingSeconds)->toBeGreaterThan(24.9)
        ->toBeLessThan(25.1);

    $firstCorrelationId = $diagnostics->correlationId();
    usleep(1_000);
    $diagnostics->beginChatTurn();
    $secondStartedAt = $diagnostics->chatTurnStartedAt();
    $secondDeadline = geminiBudgetProviderForTest(30, 25, $diagnostics)->testExecutionDeadline();
    $secondRemainingSeconds = ($secondDeadline - hrtime(true)) / 1_000_000_000;

    expect($diagnostics->correlationId())->not->toBe($firstCorrelationId)
        ->and($secondStartedAt)->toBeGreaterThan($startedAt)
        ->and($secondRemainingSeconds)->toBeGreaterThan(24.9)
        ->toBeLessThan(25.1);

    $diagnostics->beginChatTurn();
    $startedAt = $diagnostics->chatTurnStartedAt();
    $phpLimitedDeadline = geminiBudgetProviderForTest(10, 25, $diagnostics)->testExecutionDeadline();

    expect(($phpLimitedDeadline - $startedAt) / 1_000_000_000)
        ->toBeGreaterThan(9.9)
        ->toBeLessThan(10.1);
});

it('menjalankan giliran function calling penuh selama anggaran eksekusi masih tersedia', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month'], 'id' => 'call-1'],
        ]),
        geminiFcTextResponse('Pengeluaranmu bulan ini Rp150.000.'),
    ]);
    $executor = new GeminiFcTestExecutor(results: ['get_financial_summary' => ['expense' => 150000]]);

    $result = geminiBudgetProviderForTest(30, 30)->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Berapa pengeluaran saya?']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    );

    expect($result->content)->toBe('Pengeluaranmu bulan ini Rp150.000.')
        ->and($requests)->toHaveCount(2)
        ->and($executor->calls)->toHaveCount(1);
});

it('stops with a 504 before calling the provider when the execution budget is already spent', function () {
    $executor = new GeminiFcTestExecutor;

    $exception = null;

    try {
        geminiBudgetProviderForTest(30, 1)->replyWithTools(
            'System',
            [['role' => 'user', 'content' => 'Halo']],
            geminiFcDefinitions(),
            $executor,
            3,
            5,
        );
    } catch (AiChatException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(AiChatException::class)
        ->and($exception->statusCode())->toBe(504)
        ->and($exception->getMessage())->toBe('Layanan i-AI tidak merespons tepat waktu. Silakan coba lagi.');

    Http::assertNothingSent();
    expect($executor->calls)->toHaveCount(0);
});

it('does not execute a financial tool when Gemini returns its function call after the deadline reserve', function () {
    Http::fake(function () {
        usleep(3_100_000);

        return Http::response(geminiFcFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
        ]));
    });
    $executor = new GeminiFcTestExecutor(results: ['get_financial_summary' => ['expense' => 150000]]);

    expect(fn () => geminiBudgetProviderForTest(0, 4)->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Berapa pengeluaran saya?']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    ))->toThrow(AiChatException::class, 'Layanan i-AI tidak merespons tepat waktu');

    Http::assertSentCount(1);
    expect($executor->calls)->toHaveCount(0);
});

it('stops after Gemini returns a function call when the tool leaves no synthesis budget', function () {
    $captured = new ArrayObject;
    Http::fake(function (ClientRequest $request) use ($captured) {
        $captured->append($request);

        if ($captured->count() === 1) {
            usleep(1_850_000);

            return Http::response(geminiFcFunctionCallResponse([
                ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
            ]));
        }

        return Http::response(geminiFcTextResponse('Jawaban ini tidak boleh tercapai.'));
    });

    $executor = new GeminiFcTestExecutor(
        results: ['get_financial_summary' => ['expense' => 150000]],
        afterCall: fn () => usleep(250_000),
    );
    $exception = null;

    try {
        geminiBudgetProviderForTest(0, 5)->replyWithTools(
            'System',
            [['role' => 'user', 'content' => 'Berapa pengeluaran saya?']],
            geminiFcDefinitions(),
            $executor,
            3,
            5,
        );
    } catch (AiChatException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(AiChatException::class)
        ->and($exception->statusCode())->toBe(504);

    expect($captured)->toHaveCount(1)
        ->and($executor->calls)->toHaveCount(1);
});

it('stops before the next provider request when tool execution exhausts the remaining budget', function () {
    $requests = geminiFcFakeSequence([
        geminiFcFunctionCallResponse([
            ['name' => 'get_financial_summary', 'args' => ['period' => 'current_month']],
        ]),
        geminiFcTextResponse('Jawaban ini tidak boleh tercapai.'),
    ]);
    $executor = new GeminiFcTestExecutor(
        results: ['get_financial_summary' => ['expense' => 150000]],
        afterCall: fn () => usleep(1_100_000),
    );

    expect(fn () => geminiBudgetProviderForTest(0, 4)->replyWithTools(
        'System',
        [['role' => 'user', 'content' => 'Berapa pengeluaran saya?']],
        geminiFcDefinitions(),
        $executor,
        3,
        5,
    ))->toThrow(AiChatException::class, 'Layanan i-AI tidak merespons tepat waktu');

    Http::assertSentCount(1);
    expect($requests)->toHaveCount(1)
        ->and($executor->calls)->toHaveCount(1);
});
