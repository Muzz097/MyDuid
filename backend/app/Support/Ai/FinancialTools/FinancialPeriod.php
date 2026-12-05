<?php

namespace App\Support\Ai\FinancialTools;

use Carbon\Carbon;

/**
 * Periode finansial yang sudah diresolusi secara deterministik.
 *
 * Rentang selalu memakai batas hari penuh di timezone Asia/Jakarta.
 */
final class FinancialPeriod
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly Carbon $from,
        public readonly Carbon $to,
    ) {}

    /**
     * Representasi aman untuk dikembalikan ke AI.
     *
     * @return array{key: string, label: string, from: string, to: string}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
        ];
    }
}
