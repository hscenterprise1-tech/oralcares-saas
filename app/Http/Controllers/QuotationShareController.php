<?php

namespace App\Http\Controllers;

use App\ActivityType;
use App\Models\CompanyQuotation;
use App\QuotationStatus;
use App\Services\CompanyDocumentService;
use App\Services\CRM\DealAlerts;

/**
 * What the client opens from the link in their email or WhatsApp.
 *
 * There is no login here, so the signed, expiring URL is the whole of the
 * authentication: it names one quotation and cannot be edited to name another.
 * Only a quotation that has actually been sent is shown — a draft, a rejected
 * one or an expired one is treated as not found rather than leaked.
 */
class QuotationShareController extends Controller
{
    private const SHAREABLE = [
        QuotationStatus::Sent,
        QuotationStatus::Negotiation,
        QuotationStatus::Approved,
    ];

    public function __construct(private readonly CompanyDocumentService $documents) {}

    public function show(CompanyQuotation $quotation)
    {
        abort_unless(in_array($quotation->status, self::SHAREABLE, true), 404);

        $this->recordFirstOpen($quotation);

        return $this->documents->pdf(
            'crm.quotation_printable',
            $this->documents->quotation($quotation),
            $this->documents->filename($quotation->quotation_number, "quotation-{$quotation->id}", "-v{$quotation->version}"),
            "Quotation {$quotation->quotation_number} (v{$quotation->version})",
            (string) $quotation->quotation_number,
        );
    }

    /**
     * The rep is told the client has looked, once. Opening it again changes nothing.
     */
    private function recordFirstOpen(CompanyQuotation $quotation): void
    {
        if ($quotation->client_opened_at !== null) {
            return;
        }

        $quotation->forceFill(['client_opened_at' => now()])->save();

        $quotation->lead?->activities()->create([
            'user_id' => null,
            'type' => ActivityType::Quotation,
            'description' => "The client opened quotation {$quotation->quotation_number}.",
            'properties' => ['quotation_id' => $quotation->id],
        ]);

        /* A client reading the quote is the best moment to call; a failure here must never stop them seeing it. */
        rescue(fn () => app(DealAlerts::class)->quotationOpened($quotation));
    }
}
