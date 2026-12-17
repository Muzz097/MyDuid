<?php

namespace App\Support\Ai\SmartActions;

use App\Exceptions\FinancialToolException;
use Illuminate\Support\Facades\Validator;

abstract class AbstractSmartActionTool implements SmartActionTool
{
    /**
     * Tolak parameter di luar skema, lalu validasi tipe dan nilai.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws FinancialToolException
     */
    public function validate(array $input): array
    {
        $allowed = array_keys($this->rules());
        $unknown = array_values(array_diff(array_keys($input), $allowed));

        if ($unknown !== []) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak dikenal.',
                ['input' => ['Parameter tidak dikenal: '.implode(', ', $unknown).'.']],
            );
        }

        $validator = Validator::make($input, $this->rules(), $this->messages());

        if ($validator->fails()) {
            throw new FinancialToolException(
                'Parameter tool keuangan tidak valid.',
                $validator->errors()->toArray(),
            );
        }

        return $validator->validated();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [];
    }
}
