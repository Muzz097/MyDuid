<?php

namespace App\Exceptions;

/**
 * Tool tidak ada di whitelist registry.
 *
 * Nama tool tidak direfleksikan ke pesan agar input model tidak bocor.
 */
class UnknownFinancialToolException extends FinancialToolException
{
    public function __construct()
    {
        parent::__construct('Tool keuangan tidak dikenal.');
    }
}
