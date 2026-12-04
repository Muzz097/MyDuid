<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;

class GeminiDiagnostics
{
    public function correlationId(): string
    {
        $headerId = request()?->header('X-Request-Id');
        if (is_string($headerId)) {
            $trimmed = trim($headerId);
            if ($trimmed !== '' && strlen($trimmed) <= 100 && preg_match('/^[a-zA-Z0-9._:-]+$/', $trimmed) === 1) {
                return $trimmed;
            }
        }

        return Str::uuid()->toString();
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
