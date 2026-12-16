<?php

namespace App\Support\Ai\FinancialTools\Tools;

use App\Models\User;
use App\Services\ProactiveInsightService;
use App\Support\Ai\FinancialTools\AbstractFinancialTool;

/**
 * Insight keuangan proaktif yang sudah dihitung backend.
 *
 * Tool ini tidak menerima parameter apa pun. Identitas pengguna berasal dari
 * argumen User yang diberikan backend terpercaya, dan hasilnya hanya
 * menjelaskan kondisi yang sudah terverifikasi oleh ProactiveInsightService.
 */
class GetFinancialInsightsTool extends AbstractFinancialTool
{
    public function __construct(private readonly ProactiveInsightService $insights) {}

    public function name(): string
    {
        return 'get_financial_insights';
    }

    public function description(): string
    {
        return 'Insight keuangan proaktif pengguna untuk bulan berjalan, maksimal tiga, yang sudah dihitung backend dari perubahan pengeluaran, perubahan kategori, anggaran aktif, dan pengeluaran tidak biasa. Setiap insight memuat tipe, tingkat kepentingan, periode, dasar perhitungan, metrik pendukung, dan bukti. Gunakan tool ini ketika pengguna menanyakan hal yang perlu diperhatikan atau kondisi keuangan penting.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => (object) [],
            'additionalProperties' => false,
        ];
    }

    public function rules(): array
    {
        return [];
    }

    public function execute(User $user, array $input): array
    {
        return $this->insights->forUser($user);
    }
}
