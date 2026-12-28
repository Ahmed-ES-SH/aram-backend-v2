<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ListInvoicesRequest;
use App\Http\Resources\Billing\InvoiceResource;
use App\Models\Invoice;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class InvoiceController extends Controller
{
    use ApiResponse;

    /**
     * List invoices, newest first.
     *
     * Admin only. Filter by `status` (`refund_due` and `needs_review` are the payments an admin
     * has to settle by hand) and by `invoice_type`. 20 per page.
     */
    public function index(ListInvoicesRequest $request): JsonResponse
    {
        $invoices = Invoice::with('owner')
            ->when($request->validated('status'), fn ($query, string $status) => $query->where('status', $status))
            ->when($request->validated('invoice_type'), fn ($query, string $type) => $query->where('invoice_type', $type))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return $this->paginationResponse($invoices->through(fn (Invoice $invoice) => new InvoiceResource($invoice)));
    }
}
