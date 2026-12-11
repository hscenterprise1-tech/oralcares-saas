<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\DiscountRequest;
use App\Services\Billing\DiscountRequests;
use App\Services\ClinicContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The owner's yes or no to a discount, from the Approvals page.
 */
class DiscountRequestController extends Controller
{
    public function __construct(protected ClinicContext $context, protected DiscountRequests $discounts) {}

    public function approve(Request $request, int $discount): RedirectResponse
    {
        return $this->decide($request, $discount, true);
    }

    public function reject(Request $request, int $discount): RedirectResponse
    {
        return $this->decide($request, $discount, false);
    }

    private function decide(Request $request, int $discount, bool $approve): RedirectResponse
    {
        $clinic = $this->context->clinic() ?? abort(403);
        $record = DiscountRequest::query()->where('clinic_id', $clinic->id)->findOrFail($discount);

        try {
            $this->discounts->decide($clinic, $record, $approve, $request->user());
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['discount' => $e->getMessage()]);
        }

        return back()->with('success', $approve ? 'Discount given.' : 'Discount refused.');
    }
}
