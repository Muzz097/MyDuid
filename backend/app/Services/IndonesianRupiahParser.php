<?php

namespace App\Services;

class IndonesianRupiahParser
{
    private const MAX_AMOUNT = 9000000000000;

    /**
     * Return a Rupiah amount only when the transcript contains one unambiguous amount.
     */
    public function parse(string $transcript): ?int
    {
        $text = mb_strtolower($transcript);
        if (preg_match('/\b(?:sekitar|kira-kira|kurang lebih|lebih kurang)\b/u', $text) === 1) {
            return null;
        }
        if (preg_match('/\b(?:ribu|rebu|juta|miliar|milyar)\s+setengah\b/u', $text) === 1) {
            return null;
        }

        $explicitAmounts = [];
        $contextualAmounts = [];

        preg_match_all(
            '/(?<![\p{L}\p{N}])(?<currency>rp\.?\s*)?(?<number>\d[\d.,]*)(?:\s*(?<scale>ribu|rebu|rb|juta|jt|miliar|milyar|k|b)(?![\p{L}]))?(?:\s*(?<unit>rupiah|perak))?/iu',
            $text,
            $digitMatches,
            PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL,
        );

        foreach ($digitMatches['number'] as $index => $numberMatch) {
            $numberText = $numberMatch[0];
            $offset = $numberMatch[1];
            $currency = $digitMatches['currency'][$index][0] ?? null;
            $scale = $digitMatches['scale'][$index][0] ?? null;
            $unit = $digitMatches['unit'][$index][0] ?? null;

            $isExplicitAmount = $scale !== null || $currency !== null || $unit !== null;
            if (! $isExplicitAmount && ! $this->hasAmountCueNear($text, $offset)) {
                continue;
            }

            if (strpbrk($numberText, '.,') !== false) {
                preg_match_all('/[.,]/', $numberText, $separators);
                if (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/D', $numberText) !== 1
                    || count(array_unique($separators[0])) !== 1) {
                    continue;
                }
            }

            $digits = str_replace([',', '.'], '', $numberText);
            if (! ctype_digit($digits)) {
                continue;
            }

            $multiplier = $this->scaleMultiplier($scale);
            $base = (int) $digits;

            if ($base > intdiv(self::MAX_AMOUNT, $multiplier)) {
                continue;
            }

            if ($isExplicitAmount) {
                $explicitAmounts[] = $base * $multiplier;
            } else {
                $contextualAmounts[] = $base * $multiplier;
            }
        }

        preg_match_all(
            '/(?<![\p{L}])(?<number>(?:(?:nol|satu|sebelas|sepuluh|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|seratus|seribu|sepuluh|puluh|belas|ratus)[\s-]+)*(?:nol|satu|sebelas|sepuluh|dua|tiga|empat|lima|enam|tujuh|delapan|sembilan|seratus|seribu|sepuluh|puluh|belas|ratus))\s+(?<scale>ribu|rebu|juta|miliar|milyar|rupiah|perak)\b/iu',
            $text,
            $wordMatches,
            PREG_SET_ORDER,
        );

        foreach ($wordMatches as $match) {
            $base = $this->parseNumberWords($match['number']);
            if ($base === null) {
                continue;
            }

            $scale = mb_strtolower($match['scale']);
            $multiplier = in_array($scale, ['rupiah', 'perak'], true)
                ? 1
                : $this->scaleMultiplier($scale);

            if ($base > intdiv(self::MAX_AMOUNT, $multiplier)) {
                continue;
            }

            $explicitAmounts[] = $base * $multiplier;
        }

        $amounts = array_merge(
            $explicitAmounts !== [] ? $explicitAmounts : $contextualAmounts,
        );
        $amounts = array_values(array_unique(array_filter(
            $amounts,
            fn (int $amount): bool => $amount > 0 && $amount <= self::MAX_AMOUNT,
        )));

        return count($amounts) === 1 ? $amounts[0] : null;
    }

    private function hasAmountCueNear(string $text, int $offset): bool
    {
        $prefix = substr($text, max(0, $offset - 45), min(45, $offset));
        $suffix = substr($text, $offset, 45);
        $cues = '(?:nominal|sebesar|total|harga|bayar|membayar|beli|membeli|belanja|pengeluaran|pemasukan|transaksi|uang|terima|menerima|gaji|jajan|top\s*up|isi\s+saldo)';

        if (preg_match('/\b(?:tanggal|tgl|tahun|bulan)\s*$/u', $prefix) === 1) {
            return false;
        }

        return preg_match('/\b'.$cues.'\b[^0-9.!?]{0,40}$/u', $prefix) === 1
            || preg_match('/^[^0-9.!?]{0,20}\b'.$cues.'\b/u', $suffix) === 1;
    }

    private function scaleMultiplier(?string $scale): int
    {
        return match (mb_strtolower((string) $scale)) {
            'ribu', 'rebu', 'rb', 'k' => 1000,
            'juta', 'jt' => 1000000,
            'miliar', 'milyar', 'b' => 1000000000,
            default => 1,
        };
    }

    private function parseNumberWords(string $words): ?int
    {
        $tokens = preg_split('/[\s-]+/u', mb_strtolower(trim($words)));
        if (! is_array($tokens)) {
            return null;
        }

        $units = [
            'nol' => 0,
            'satu' => 1,
            'dua' => 2,
            'tiga' => 3,
            'empat' => 4,
            'lima' => 5,
            'enam' => 6,
            'tujuh' => 7,
            'delapan' => 8,
            'sembilan' => 9,
            'sepuluh' => 10,
            'sebelas' => 11,
        ];
        $group = 0;
        $current = 0;

        foreach ($tokens as $token) {
            if (isset($units[$token])) {
                $current += $units[$token];

                continue;
            }

            if ($token === 'puluh') {
                $group += max(1, $current) * 10;
                $current = 0;

                continue;
            }

            if ($token === 'belas') {
                $group += 10 + $current;
                $current = 0;

                continue;
            }

            if ($token === 'ratus') {
                $group += max(1, $current) * 100;
                $current = 0;

                continue;
            }

            if ($token === 'seratus') {
                $group += 100;

                continue;
            }

            if ($token === 'seribu') {
                $group += 1000;

                continue;
            }

            return null;
        }

        return $group + $current;
    }
}
