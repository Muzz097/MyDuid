<?php

namespace App\Support\Ai;

/**
 * Jawaban akhir provider. Metadata hanya berisi informasi teknis yang aman.
 */
final readonly class AiChatResult
{
    /**
     * @param  array<string, int|float>  $usage
     * @param  array<string, mixed>|null  $insight  Insight terstruktur yang seluruh
     *                                              angka finansialnya berasal dari
     *                                              hasil financial tool backend.
     */
    public function __construct(
        public string $content,
        public string $provider,
        public string $model,
        public array $usage = [],
        public ?array $insight = null,
    ) {}

    /**
     * Salin hasil provider dengan insight terstruktur opsional. Bila insight
     * null (misalnya provider teks tanpa tool), hasil asli dikembalikan apa
     * adanya agar kontrak lama tetap utuh.
     *
     * @param  array<string, mixed>|null  $insight
     */
    public function withInsight(?array $insight): self
    {
        if ($insight === null) {
            return $this;
        }

        return new self(
            content: $this->content,
            provider: $this->provider,
            model: $this->model,
            usage: $this->usage,
            insight: $insight,
        );
    }
}
