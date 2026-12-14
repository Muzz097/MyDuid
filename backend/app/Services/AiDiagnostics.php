<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiDiagnostics
{
    private const CORRELATION_ID_ATTRIBUTE = 'myduid.ai_correlation_id';

    private const TURN_STARTED_AT_ATTRIBUTE = 'myduid.ai_turn_started_at';

    private const TURN_PHASE_ATTRIBUTE = 'myduid.ai_turn_phase';

    private const TOOL_CALL_COUNT_ATTRIBUTE = 'myduid.ai_tool_call_count';

    private const EXECUTED_TOOL_CALL_COUNT_ATTRIBUTE = 'myduid.ai_executed_tool_call_count';

    public function beginChatTurn(): string
    {
        $request = request();
        $correlationId = $this->validatedCorrelationId($request->header('X-Request-Id'))
            ?? Str::uuid()->toString();

        $request->attributes->set(self::CORRELATION_ID_ATTRIBUTE, $correlationId);
        $request->attributes->set(self::TURN_STARTED_AT_ATTRIBUTE, hrtime(true));
        $request->attributes->set(self::TURN_PHASE_ATTRIBUTE, 'chat_started');
        $request->attributes->set(self::TOOL_CALL_COUNT_ATTRIBUTE, 0);
        $request->attributes->set(self::EXECUTED_TOOL_CALL_COUNT_ATTRIBUTE, 0);

        return $correlationId;
    }

    public function ensureChatTurn(): string
    {
        $startedAt = request()->attributes->get(self::TURN_STARTED_AT_ATTRIBUTE);

        if (! is_int($startedAt) && ! is_float($startedAt)) {
            return $this->beginChatTurn();
        }

        return $this->correlationId();
    }

    public function correlationId(): string
    {
        $request = request();
        $existing = $request->attributes->get(self::CORRELATION_ID_ATTRIBUTE);

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $correlationId = $this->validatedCorrelationId($request->header('X-Request-Id'))
            ?? Str::uuid()->toString();
        $request->attributes->set(self::CORRELATION_ID_ATTRIBUTE, $correlationId);

        return $correlationId;
    }

    public function chatTurnStartedAt(): int|float
    {
        $startedAt = request()->attributes->get(self::TURN_STARTED_AT_ATTRIBUTE);

        return is_int($startedAt) || is_float($startedAt) ? $startedAt : hrtime(true);
    }

    public function setPhase(string $phase): void
    {
        request()->attributes->set(self::TURN_PHASE_ATTRIBUTE, $phase);
    }

    public function setToolCallCount(int $count): void
    {
        request()->attributes->set(self::TOOL_CALL_COUNT_ATTRIBUTE, max(0, $count));
    }

    public function setExecutedToolCallCount(int $count): void
    {
        request()->attributes->set(self::EXECUTED_TOOL_CALL_COUNT_ATTRIBUTE, max(0, $count));
    }

    public function finishChatTurn(int $statusCode): void
    {
        $request = request();
        $startedAt = $this->chatTurnStartedAt();
        $level = $statusCode >= 500 ? 'warning' : ($statusCode >= 400 ? 'notice' : 'info');

        Log::log($level, 'AI chat turn completed.', [
            'service' => 'ai_chat',
            'correlation_id' => $this->correlationId(),
            'request_id' => $this->correlationId(),
            'duration_ms' => $this->durationMs($startedAt),
            'phase' => $request->attributes->get(self::TURN_PHASE_ATTRIBUTE, 'unknown'),
            'tool_call_count' => $request->attributes->get(self::TOOL_CALL_COUNT_ATTRIBUTE, 0),
            'executed_tool_call_count' => $request->attributes->get(self::EXECUTED_TOOL_CALL_COUNT_ATTRIBUTE, 0),
            'http_status' => $statusCode,
            'error_category' => $statusCode >= 500 ? 'chat_failed' : null,
        ]);
    }

    private function validatedCorrelationId(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' && strlen($trimmed) <= 100 && preg_match('/^[a-zA-Z0-9._:-]+$/', $trimmed) === 1
            ? $trimmed
            : null;
    }

    public function durationMs(int|float $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }

    /**
     * @return array{error_category: string, curl_error_code?: int}
     */
    public function classifyConnectionException(ConnectionException $exception): array
    {
        $message = strtolower($exception->getMessage());
        $curlCode = null;
        if (preg_match('/curl error (\d+)/i', $message, $matches) === 1) {
            $curlCode = (int) $matches[1];
        }

        $category = 'connection_error';
        if ($curlCode === 28 || str_contains($message, 'timeout') || str_contains($message, 'timed out')) {
            $category = 'timeout';
        } elseif (in_array($curlCode, [35, 58, 60, 77], true)
            || str_contains($message, 'ssl')
            || str_contains($message, 'certificate')) {
            $category = 'ssl_certificate_error';
        } elseif ($curlCode === 6 || str_contains($message, 'could not resolve host')) {
            $category = 'dns_error';
        } elseif ($curlCode === 7) {
            $category = 'connection_refused';
        }

        $context = ['error_category' => $category];
        if ($curlCode !== null) {
            $context['curl_error_code'] = $curlCode;
        }

        return $context;
    }

    public function classifyHttpStatus(int $status): string
    {
        return match (true) {
            $status === 429 => 'quota_exceeded',
            in_array($status, [401, 403], true) => 'auth_error',
            in_array($status, [400, 404], true) => 'model_unavailable',
            in_array($status, [408, 504], true) => 'provider_timeout',
            default => 'provider_error',
        };
    }
}
