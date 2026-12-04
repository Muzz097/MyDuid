<?php

use App\Exceptions\AiChatException;
use App\Services\AiDiagnostics;
use App\Services\GeminiProvider;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

function geminiProviderForTest(string $apiKey = 'test-gemini-key', string $model = 'gemini-test'): GeminiProvider
{
    return new GeminiProvider(
        apiKey: $apiKey,
        model: $model,
        baseUrl: 'https://generativelanguage.googleapis.com/v1beta',
        timeout: 60,
        connectTimeout: 10,
        maxOutputTokens: 250,
        diagnostics: new AiDiagnostics,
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
