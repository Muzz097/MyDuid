<?php

namespace App\Support\Ai\FinancialTools;

use App\Exceptions\FinancialToolException;
use Carbon\Carbon;
use Illuminate\Validation\Rule;

/**
 * Resolusi periode yang deterministik menggunakan timezone Asia/Jakarta.
 */
class PeriodResolver
{
    public const CURRENT_MONTH = 'current_month';

    public const PREVIOUS_MONTH = 'previous_month';

    public const LAST_7_DAYS = 'last_7_days';

    public const LAST_30_DAYS = 'last_30_days';

    public const CUSTOM = 'custom';

    public const PERIODS = [
        self::CURRENT_MONTH,
        self::PREVIOUS_MONTH,
        self::LAST_7_DAYS,
        self::LAST_30_DAYS,
        self::CUSTOM,
    ];

    public const MAX_CUSTOM_RANGE_DAYS = 366;

    private const MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Aturan validasi bersama untuk parameter periode.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'period' => ['required', 'string', Rule::in(self::PERIODS)],
            'from' => ['nullable', 'string', 'date_format:Y-m-d', 'required_if:period,'.self::CUSTOM],
            'to' => ['nullable', 'string', 'date_format:Y-m-d', 'required_if:period,'.self::CUSTOM, 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'period.required' => 'Periode wajib diisi.',
            'period.in' => 'Periode harus salah satu dari: '.implode(', ', self::PERIODS).'.',
            'from.required_if' => 'Tanggal mulai wajib diisi untuk periode custom.',
            'from.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'to.required_if' => 'Tanggal akhir wajib diisi untuk periode custom.',
            'to.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'to.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ];
    }

    /**
     * Properti JSON schema bersama untuk parameter periode.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schemaProperties(): array
    {
        return [
            'period' => [
                'type' => 'string',
                'enum' => self::PERIODS,
                'description' => 'Periode analisis. Gunakan custom bersama from dan to.',
            ],
            'from' => [
                'type' => 'string',
                'format' => 'date',
                'description' => 'Tanggal mulai YYYY-MM-DD. Wajib hanya jika period=custom.',
            ],
            'to' => [
                'type' => 'string',
                'format' => 'date',
                'description' => 'Tanggal akhir YYYY-MM-DD. Wajib hanya jika period=custom.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws FinancialToolException
     */
    public function resolve(array $input): FinancialPeriod
    {
        $key = (string) $input['period'];
        $now = Carbon::now('Asia/Jakarta')->startOfDay();

        if ($key !== self::CUSTOM && (array_key_exists('from', $input) || array_key_exists('to', $input))) {
            throw new FinancialToolException(
                'Parameter from dan to hanya digunakan untuk periode custom.',
                ['period' => ['Parameter from dan to hanya digunakan untuk periode custom.']],
            );
        }

        switch ($key) {
            case self::CURRENT_MONTH:
                $from = $now->copy()->startOfMonth();
                $to = $now->copy()->endOfMonth();
                $label = 'Bulan ini ('.$this->monthLabel($from).')';
                break;
            case self::PREVIOUS_MONTH:
                $from = $now->copy()->subMonthNoOverflow()->startOfMonth();
                $to = $from->copy()->endOfMonth();
                $label = 'Bulan lalu ('.$this->monthLabel($from).')';
                break;
            case self::LAST_7_DAYS:
                $from = $now->copy()->subDays(6);
                $to = $now->copy();
                $label = '7 hari terakhir';
                break;
            case self::LAST_30_DAYS:
                $from = $now->copy()->subDays(29);
                $to = $now->copy();
                $label = '30 hari terakhir';
                break;
            case self::CUSTOM:
                $from = Carbon::createFromFormat('Y-m-d', (string) $input['from'], 'Asia/Jakarta')->startOfDay();
                $to = Carbon::createFromFormat('Y-m-d', (string) $input['to'], 'Asia/Jakarta')->startOfDay();
                $label = 'Rentang khusus';
                break;
            default:
                // Tidak dapat tercapai karena sudah divalidasi, tetapi tetap aman.
                throw new FinancialToolException('Periode tidak dikenal.', ['period' => ['Periode tidak dikenal.']]);
        }

        if ($from->gt($to)) {
            throw new FinancialToolException(
                'Tanggal akhir harus sama atau setelah tanggal mulai.',
                ['to' => ['Tanggal akhir harus sama atau setelah tanggal mulai.']],
            );
        }

        if ($from->diffInDays($to) > self::MAX_CUSTOM_RANGE_DAYS) {
            throw new FinancialToolException(
                'Rentang tanggal maksimal '.self::MAX_CUSTOM_RANGE_DAYS.' hari.',
                ['to' => ['Rentang tanggal maksimal '.self::MAX_CUSTOM_RANGE_DAYS.' hari.']],
            );
        }

        return new FinancialPeriod($key, $label, $from, $to);
    }

    private function monthLabel(Carbon $date): string
    {
        return self::MONTHS[(int) $date->month].' '.$date->year;
    }
}
