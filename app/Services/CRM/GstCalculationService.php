<?php

namespace App\Services\CRM;

/**
 * The one place GST is computed.
 *
 * India's GST splits one tax figure into two different shapes depending on
 * where the two parties sit: CGST+SGST when the seller and the customer are
 * in the same state, IGST when they are not. Getting this wrong is not a
 * rounding error, it is the wrong tax law applied to the transaction — so
 * this is the only class allowed to decide it, and every other surface
 * (the quotation service, the PDF, the printable view, the tax invoice)
 * reads the numbers this produces rather than re-deriving them.
 *
 * Deliberately conservative about the one judgement call it makes: if either
 * party's state is unknown, it will not guess which split applies. The total
 * tax still computes correctly — the rate is not in question — only the
 * CGST/SGST-vs-IGST breakdown is withheld until both states are on record.
 */
class GstCalculationService
{
    /**
     * @return array{
     *     taxable_amount: float,
     *     gst_rate: float,
     *     tax_type: ?string,
     *     cgst_amount: float,
     *     sgst_amount: float,
     *     igst_amount: float,
     *     total_tax: float,
     * }
     */
    public function calculate(
        float $taxableAmount,
        ?string $sellerState,
        ?string $customerState,
        float $gstRate,
    ): array {
        $taxableAmount = max(0.0, round($taxableAmount, 2));

        return $this->breakdown($taxableAmount, round($taxableAmount * $gstRate / 100, 2), $sellerState, $customerState, $gstRate);
    }

    /**
     * The same breakdown for an amount that already contains its GST. The
     * taxable value and the tax always add back to exactly what was asked for.
     *
     * @return array{
     *     taxable_amount: float,
     *     gst_rate: float,
     *     tax_type: ?string,
     *     cgst_amount: float,
     *     sgst_amount: float,
     *     igst_amount: float,
     *     total_tax: float,
     * }
     */
    public function calculateInclusive(
        float $amountWithGst,
        ?string $sellerState,
        ?string $customerState,
        float $gstRate,
    ): array {
        $amountWithGst = max(0.0, round($amountWithGst, 2));
        $taxableAmount = round($amountWithGst / (1 + $gstRate / 100), 2);

        return $this->breakdown($taxableAmount, round($amountWithGst - $taxableAmount, 2), $sellerState, $customerState, $gstRate);
    }

    /**
     * A catalogue price with its GST taken out: the part that is our revenue,
     * which is what MRR and deal values are counted in.
     */
    public function netOfListPrice(float $price): float
    {
        return config('commercial.prices_include_gst')
            ? round($price / (1 + (float) config('commercial.default_gst_rate', 18.00) / 100), 2)
            : round($price, 2);
    }

    /** A revenue figure put back into catalogue terms, to bill it. */
    public function listPriceOfNet(float $net): float
    {
        return config('commercial.prices_include_gst')
            ? round($net * (1 + (float) config('commercial.default_gst_rate', 18.00) / 100), 2)
            : round($net, 2);
    }

    /**
     * @return array{
     *     taxable_amount: float,
     *     gst_rate: float,
     *     tax_type: ?string,
     *     cgst_amount: float,
     *     sgst_amount: float,
     *     igst_amount: float,
     *     total_tax: float,
     * }
     */
    protected function breakdown(float $taxableAmount, float $totalTax, ?string $sellerState, ?string $customerState, float $gstRate): array
    {
        /*
         * No tax, no type. A 0%-rated quotation has nothing to categorise as
         * CGST/SGST or IGST even when both states are known — there is no
         * tax line for the type to describe.
         */
        $taxType = $totalTax > 0.0 ? $this->resolveTaxType($sellerState, $customerState) : null;

        if ($taxType === null || $totalTax <= 0.0) {
            return [
                'taxable_amount' => $taxableAmount,
                'gst_rate' => $gstRate,
                'tax_type' => $taxType,
                'cgst_amount' => 0.0,
                'sgst_amount' => 0.0,
                'igst_amount' => 0.0,
                'total_tax' => $totalTax,
            ];
        }

        if ($taxType === 'igst') {
            return [
                'taxable_amount' => $taxableAmount,
                'gst_rate' => $gstRate,
                'tax_type' => 'igst',
                'cgst_amount' => 0.0,
                'sgst_amount' => 0.0,
                'igst_amount' => $totalTax,
                'total_tax' => $totalTax,
            ];
        }

        /*
         * CGST and SGST split the same total exactly in half. A total with
         * an odd paisa (e.g. ₹0.01) cannot split evenly, so the remainder is
         * assigned to SGST rather than left unaccounted for — CGST is always
         * the rounded-down half, SGST is whatever makes the two sum back to
         * the total.
         */
        $cgst = round($totalTax / 2, 2);
        $sgst = round($totalTax - $cgst, 2);

        return [
            'taxable_amount' => $taxableAmount,
            'gst_rate' => $gstRate,
            'tax_type' => 'cgst_sgst',
            'cgst_amount' => $cgst,
            'sgst_amount' => $sgst,
            'igst_amount' => 0.0,
            'total_tax' => $totalTax,
        ];
    }

    /**
     * 'cgst_sgst' | 'igst' | null — null when either state is missing, which
     * is a fact to render honestly, never a reason to default to one or the
     * other.
     */
    protected function resolveTaxType(?string $sellerState, ?string $customerState): ?string
    {
        $seller = $this->normalizeState($sellerState);
        $customer = $this->normalizeState($customerState);

        if ($seller === null || $customer === null) {
            return null;
        }

        return $seller === $customer ? 'cgst_sgst' : 'igst';
    }

    protected function normalizeState(?string $state): ?string
    {
        $state = trim((string) $state);

        return $state === '' ? null : mb_strtolower($state);
    }
}
