<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payments\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * The payment provider's callback for money paid through a payment link.
 *
 * Nothing here is behind a login, so the signature is the whole of the
 * authentication. It is checked over the raw body exactly as received, before
 * anything is parsed, and an unconfigured secret refuses everything: a missing
 * setting must never become an open door that lets a stranger mark a quotation
 * paid.
 */
class PaymentGatewayWebhookController extends Controller
{
    public function __construct(protected OnlinePaymentService $payments) {}

    public function razorpay(Request $request): JsonResponse
    {
        $gateway = $this->payments->gateway();

        if (! $gateway || $gateway->name() !== 'razorpay') {
            return response()->json(['status' => 'not_enabled'], 404);
        }

        if (! $gateway->verifyWebhook($request->getContent(), $request->header('X-Razorpay-Signature'))) {
            Log::warning('Payment webhook refused: signature check failed', ['gateway' => 'razorpay', 'ip' => $request->ip()]);

            return response()->json(['status' => 'invalid_signature'], 403);
        }

        $event = $gateway->parseWebhook($request->json()->all());

        if (! $event) {
            return response()->json(['status' => 'ignored']);
        }

        return response()->json(['status' => $this->payments->settle($gateway, $event)]);
    }
}
