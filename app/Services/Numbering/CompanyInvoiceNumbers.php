<?php

namespace App\Services\Numbering;

use App\Models\Organization;
use App\Services\Core\NumberingEngine;
use Carbon\CarbonInterface;

/**
 * The only issuer of OralCares' own tax-document numbers: invoices
 * (INV-2627-00001) and credit notes (CN-2627-00001).
 *
 * Each is one locked sequence for the provider organisation that restarts every
 * financial year, so numbers are consecutive within a year, which is what GST
 * expects of a serial. {@see NumberingEngine} holds the row lock, so call this
 * inside the transaction that saves the document: if that transaction rolls
 * back, the number goes with it and no gap is left.
 */
class CompanyInvoiceNumbers
{
    public const ENTITY = 'company_invoice';

    public const CREDIT_NOTE_ENTITY = 'company_credit_note';

    public function __construct(protected NumberingEngine $engine) {}

    public function next(Organization $provider, ?CarbonInterface $at = null): string
    {
        return $this->issue(self::ENTITY, 'INV', $provider, $at);
    }

    public function nextCreditNote(Organization $provider, ?CarbonInterface $at = null): string
    {
        return $this->issue(self::CREDIT_NOTE_ENTITY, 'CN', $provider, $at);
    }

    private function issue(string $entity, string $prefix, Organization $provider, ?CarbonInterface $at): string
    {
        $at ??= now();

        $sequence = $this->engine->issue(
            $entity,
            $provider,
            null,
            ['prefix' => $prefix, 'padding' => 5, 'reset_frequency' => 'financial_yearly'],
            $at,
        );

        $start = NumberingEngine::financialYearStart($at);
        $code = substr((string) $start->year, -2).substr((string) ($start->year + 1), -2);

        return sprintf('%s-%s-%s', $sequence->prefix ?? $prefix, $code, str_pad((string) $sequence->current_number, max((int) $sequence->padding, 1), '0', STR_PAD_LEFT));
    }
}
