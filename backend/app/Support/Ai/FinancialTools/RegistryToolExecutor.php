<?php

namespace App\Support\Ai\FinancialTools;

use App\Contracts\AiToolExecutor;
use App\Models\User;

/**
 * Menjalankan financial tool dari registry dengan identitas pengguna yang
 * diberikan backend. Argumen model tidak pernah menentukan identitas.
 *
 * Hasil yang berhasil dieksekusi dicatat agar backend dapat menyusun insight
 * terstruktur dari fakta tool, bukan dari teks model. Tool yang gagal tidak
 * dicatat karena tidak menghasilkan fakta finansial yang dapat diverifikasi.
 */
class RegistryToolExecutor implements AiToolExecutor
{
    /** @var list<array{name: string, result: array<string, mixed>}> */
    private array $executed = [];

    public function __construct(
        private readonly User $user,
        private readonly FinancialToolRegistry $registry,
    ) {}

    public function execute(string $name, array $arguments): array
    {
        $result = $this->registry->execute($this->user, $name, $arguments);

        $this->executed[] = [
            'name' => $name,
            'result' => $result,
        ];

        return $result;
    }

    /**
     * Hasil tool yang berhasil dijalankan pada giliran ini, berurutan.
     *
     * @return list<array{name: string, result: array<string, mixed>}>
     */
    public function executedTools(): array
    {
        return $this->executed;
    }
}
