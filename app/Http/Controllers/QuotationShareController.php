<?php

namespace App\Http\Controllers;

use App\ActivityType;
use App\Models\CompanyQuotation;
use App\Models\Organization;
use App\QuotationStatus;
use Barryvdh\DomPDF\Facade\Pdf;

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

    public function show(CompanyQuotation $quotation)
    {
        abort_unless(in_array($quotation->status, self::SHAREABLE, true), 404);

        $this->recordFirstOpen($quotation);

        $quotation->load(['lead', 'preparedBy.user', 'items']);

        $number = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $quotation->quotation_number) ?: "quotation-{$quotation->id}";

        return Pdf::loadView('crm.quotation_printable', [
            'quotation' => $quotation,
            'seller' => Organization::provider(),
        ])->setPaper('a4')->stream("{$number}-v{$quotation->version}.pdf");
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
    }
}
