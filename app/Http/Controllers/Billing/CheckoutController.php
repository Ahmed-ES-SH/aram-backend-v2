<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CreateCheckoutRequest;
use App\Models\Invoice;
use App\Services\Billing\CheckoutService;
use App\Support\Auth\AccountAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;

class CheckoutController extends Controller
{
    public function __construct(private CheckoutService $checkout) {}

    public function store(CreateCheckoutRequest $request): JsonResponse
    {
        try {
            $session = $this->checkout->start($request->validated(), $request->user());
        } catch (ApiErrorException $e) {
            Log::error('Stripe refused to open a checkout session.', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'The payment page could not be opened. Please try again.'], 502);
        }

        return response()->json(['data' => $session], 201);
    }

    /**
     * The payment result page polls this until the webhook has fulfilled the invoice.
     */
    public function status(Request $request, string $invoiceNumber): JsonResponse
    {
        $invoice = Invoice::where('invoice_number', $invoiceNumber)->firstOrFail();

        if (! AccountAccess::owns($request->user(), $invoice->owner_type, $invoice->owner_id)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return response()->json(['data' => [
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status,
            'invoice_type' => $invoice->invoice_type,
            'total' => $invoice->total_invoice,
            'currency' => $invoice->currency,
        ]]);
    }
}
