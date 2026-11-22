<?php

namespace App\Services\Numbering;

use App\Models\Organization;
use App\Services\Core\NumberingEngine;
use Carbon\CarbonInterface;

/**
 * The only issuer of OralCares' own tax-invoice numbers: INV-2627-00001.
 *
 * One locked sequence for the provider organisation that restarts each
 * financial year, so numbers are consecutive within a year, which is what GST
 * expects of a serial. {@see NumberingEngine} holds the row lock, so call this
 * inside the transaction that saves the invoice: if that transaction rolls
 * back, the number goes with it and no gap is left.
 */
class CompanyInvoiceNumbers
{
    public const ENTITY = 'company_invoice';

    public function __construct(protected NumberingEngine $engine) {}

    public function next(Organization $provider, ?CarbonInterface $at = null): string
    {
        $at ??= now();

        $sequence = $this->engine->issue(
            self::ENTITY,
            $provider,
            null,
            ['prefix' => 'INV', 'padding' => 5, 'reset_frequency' => 'financial_yearly'],
            $at,
        );

        $start = NumberingEngine::financialYearStart($at);
        $code = substr((string) $start->year, -2).substr((string) ($start->year + 1), -2);

        return sprintf('%s-%s-%s', $sequence->prefix ?? 'INV', $code, str_pad((string) $sequence->current_number, max((int) $sequence->padding, 1), '0', STR_PAD_LEFT));
    }
}
