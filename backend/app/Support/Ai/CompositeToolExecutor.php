<?php

namespace App\Support\Ai;

use App\Contracts\AiToolExecutor;
use App\Exceptions\UnknownFinancialToolException;
use App\Models\AiConversation;
use App\Models\User;
use App\Support\Ai\FinancialTools\FinancialToolRegistry;
use App\Support\Ai\FinancialTools\RegistryToolExecutor;
use App\Support\Ai\SmartActions\SmartActionToolRegistry;

/**
 * Menjalankan financial read-only tools dan Smart Action tools dalam satu
 * giliran percakapan.
 *
 * Hasil financial tool tetap dicatat terpisah untuk StructuredInsightBuilder.
 * Draft yang dibuat backend dicatat sebagai fakta aman untuk metadata pesan,
 * bukan diambil dari teks model.
 */
class CompositeToolExecutor implements AiToolExecutor
{
    private readonly RegistryToolExecutor $financial;

    /** @var list<array<string, mixed>> */
    private array $drafts = [];

    public function __construct(
        private readonly User $user,
        private readonly AiConversation $conversation,
        private readonly FinancialToolRegistry $financialTools,
        private readonly SmartActionToolRegistry $smartActionTools,
    ) {
        $this->financial = new RegistryToolExecutor($this->user, $this->financialTools);
    }

    public function execute(string $name, array $arguments): array
    {
        if ($this->financialTools->has($name)) {
            return $this->financial->execute($name, $arguments);
        }

        if ($this->smartActionTools->has($name)) {
            $result = $this->smartActionTools->execute(
                $this->user,
                $this->conversation,
                $name,
                $arguments,
            );

            if (isset($result['draft']) && is_array($result['draft'])) {
                $this->drafts[] = $result['draft'];
            }

            return $result;
        }

        throw new UnknownFinancialToolException;
    }

    /**
     * Hasil financial read-only tool yang berhasil dijalankan pada giliran ini.
     *
     * @return list<array{name: string, result: array<string, mixed>}>
     */
    public function executedTools(): array
    {
        return $this->financial->executedTools();
    }

    /**
     * Ringkasan draft yang benar-benar dibuat backend pada giliran ini.
     *
     * @return list<array<string, mixed>>
     */
    public function createdDrafts(): array
    {
        return $this->drafts;
    }
}
