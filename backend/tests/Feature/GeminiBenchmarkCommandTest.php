<?php

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

it('requires explicit opt-in before sending benchmark requests', function () {
    $exitCode = Artisan::call('gemini:benchmark', [
        '--runs' => 1,
        '--delay' => 0,
    ]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('memerlukan opt-in eksplisit');

    Http::assertNothingSent();
});

it('runs all benchmark scenarios sequentially and reports only sanitized metadata', function () {
    $requests = [];
    $responseId = 0;

    Http::fake(function (ClientRequest $request) use (&$requests, &$responseId) {
        $requests[] = $request;
        $payload = $request->data();
        $hasToolResponse = false;
        foreach (($payload['contents'] ?? []) as $content) {
            foreach (($content['parts'] ?? []) as $part) {
                $hasToolResponse = $hasToolResponse || isset($part['functionResponse']);
            }
        }

        $responseId++;
        if (isset($payload['tools']) && ! $hasToolResponse) {
            return Http::response([
                'responseId' => 'benchmark-'.$responseId,
                'modelVersion' => 'test-version',
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [[
                            'functionCall' => [
                                'name' => 'get_financial_summary',
                                'args' => ['period' => 'current_month'],
                            ],
                        ]],
                    ],
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 12,
                    'candidatesTokenCount' => 4,
                    'thoughtsTokenCount' => 3,
                    'totalTokenCount' => 19,
                ],
            ]);
        }

        return Http::response([
            'responseId' => 'benchmark-'.$responseId,
            'modelVersion' => 'test-version',
            'candidates' => [[
                'content' => [
                    'role' => 'model',
                    'parts' => [['text' => 'Synthetic response that must not be printed.']],
                ],
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 10,
                'candidatesTokenCount' => 5,
                'thoughtsTokenCount' => 2,
                'totalTokenCount' => 17,
            ],
        ]);
    });

    $exitCode = Artisan::call('gemini:benchmark', [
        '--live' => true,
        '--runs' => 2,
        '--delay' => 0,
    ]);
    $output = Artisan::output();

    expect($exitCode)->toBe(0)
        ->and($requests)->toHaveCount(16)
        ->and($output)->toContain('"scenario":"flash_thinking_low"')
        ->toContain('"scenario":"flash_thinking_medium"')
        ->toContain('"scenario":"flash_lite_financial_tools"')
        ->toContain('"scenario":"flash_production_shaped"')
        ->toContain('"passed":true')
        ->toContain('"attempts":2')
        ->toContain('"median_duration_ms":')
        ->not->toContain('Synthetic response that must not be printed.')
        ->not->toContain('Jalankan uji tool ringkasan bulan ini.');

    expect($requests[0]->data()['generationConfig'])->not->toHaveKey('thinkingConfig')
        ->and($requests[1]->data()['generationConfig'])->not->toHaveKey('thinkingConfig')
        ->and($requests[2]->data()['generationConfig']['thinkingConfig']['thinkingLevel'])->toBe('LOW')
        ->and($requests[3]->data()['generationConfig']['thinkingConfig']['thinkingLevel'])->toBe('LOW')
        ->and($requests[4]->data()['generationConfig']['thinkingConfig']['thinkingLevel'])->toBe('MEDIUM')
        ->and($requests[5]->data()['generationConfig']['thinkingConfig']['thinkingLevel'])->toBe('MEDIUM')
        ->and($requests[6]->data()['generationConfig'])->not->toHaveKey('thinkingConfig')
        ->and($requests[8]->data()['generationConfig']['thinkingConfig']['thinkingLevel'])->toBe('LOW')
        ->and($requests[9]->data()['generationConfig']['thinkingConfig']['thinkingLevel'])->toBe('LOW')
        ->and($requests[8]->data()['tools'][0]['functionDeclarations'])->toHaveCount(8)
        ->and($requests[9]->data()['contents'][2]['parts'][0]['functionResponse'])->toBeArray()
        ->and($requests[12]->data()['tools'][0]['functionDeclarations'])->toHaveCount(8)
        ->and($requests[12]->data()['contents'])->toHaveCount(3)
        ->and($requests[13]->data()['contents'][4]['parts'][0]['functionResponse'])->toBeArray();
});
