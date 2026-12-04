<?php

namespace App\Support\Ai;

/**
 * Jawaban akhir provider. Metadata hanya berisi informasi teknis yang aman.
 */
final readonly class AiChatResult
{
    /**
     * @param  array<string, int|float>  $usage
     */
    public function __construct(
        public string $content,
        public string $provider,
        public string $model,
        public array $usage = [],
    ) {}
}
