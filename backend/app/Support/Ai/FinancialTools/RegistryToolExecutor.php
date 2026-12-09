<?php

namespace App\Support\Ai\FinancialTools;

use App\Contracts\AiToolExecutor;
use App\Models\User;

/**
 * Menjalankan financial tool dari registry dengan identitas pengguna yang
 * diberikan backend. Argumen model tidak pernah menentukan identitas.
 */
class RegistryToolExecutor implements AiToolExecutor
{
    public function __construct(
        private readonly User $user,
        private readonly FinancialToolRegistry $registry,
    ) {}

    public function execute(string $name, array $arguments): array
    {
        return $this->registry->execute($this->user, $name, $arguments);
    }
}
