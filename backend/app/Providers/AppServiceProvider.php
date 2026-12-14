<?php

namespace App\Providers;

use App\Contracts\AiProvider;
use App\Services\AiDiagnostics;
use App\Services\GeminiProvider;
use App\Services\OpenAiProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiProvider::class, function ($app) {
            $provider = strtolower(trim((string) config('ai.provider', 'gemini')));

            if ($provider === 'gemini') {
                return new GeminiProvider(
                    apiKey: (string) config('ai.gemini.api_key', ''),
                    model: (string) config('ai.gemini.model', ''),
                    baseUrl: (string) config('ai.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'),
                    timeout: (int) config('ai.request_timeout', 60),
                    connectTimeout: (int) config('ai.connect_timeout', 10),
                    maxOutputTokens: (int) config('ai.max_output_tokens', 800),
                    diagnostics: $app->make(AiDiagnostics::class),
                    chatTimeout: (int) config('ai.chat_timeout', 25),
                    thinkingLevel: (string) config('ai.gemini.thinking_level', 'LOW'),
                );
            }

            return new OpenAiProvider(
                configuredProvider: $provider,
                apiKey: (string) config('ai.openai.api_key', ''),
                model: (string) config('ai.model', ''),
                baseUrl: (string) config('ai.openai.base_url', 'https://api.openai.com/v1'),
                timeout: (int) config('ai.request_timeout', 60),
                connectTimeout: (int) config('ai.connect_timeout', 10),
                maxOutputTokens: (int) config('ai.max_output_tokens', 800),
                diagnostics: $app->make(AiDiagnostics::class),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(strtolower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('voice-transcription', fn (Request $request) => Limit::perMinute(5)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('voice-parse', fn (Request $request) => Limit::perMinute(5)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('receipt-parse', fn (Request $request) => Limit::perMinute(5)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('ai-chat', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('ai.rate_limit_per_minute', 20)),
        )->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
