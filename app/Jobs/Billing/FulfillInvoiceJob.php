<?php

namespace App\Jobs\Billing;

use App\Models\Invoice;
use App\Models\ProvisionalData;
use App\Services\Billing\ProcessBookPaymentService;
use App\Services\Billing\ProcessCardsPaymentService;
use App\Services\Billing\ProcessServiceDealPayment;
use App\Services\Billing\ProcessServicePayment;
use App\Services\Marketing\PromotionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Delivers what an invoice paid for, once, after the gateway confirms the payment.
 */
class FulfillInvoiceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $invoiceNumber,
        public readonly int $amountPaid,
        public readonly string $currency,
    ) {}

    public function handle(): void
    {
        DB::transaction(function () {
            // The lock makes a second delivery of the same payment wait, then see 'paid' and stop.
            $invoice = Invoice::where('invoice_number', $this->invoiceNumber)->lockForUpdate()->first();

            if (! $invoice || in_array($invoice->status, Invoice::SETTLED_STATUSES, true)) {
                return;
            }

            if (! $this->paidInFull($invoice)) {
                $this->holdForReview($invoice);

                return;
            }

            $purchase = ProvisionalData::where('payment_id', $invoice->invoice_number)->first();
            $this->deliver($invoice, $purchase);

            if (! in_array($invoice->refresh()->status, Invoice::SETTLED_STATUSES, true)) {
                throw new RuntimeException("Invoice {$this->invoiceNumber} was paid but could not be fulfilled.");
            }

            if ($invoice->status === 'paid') {
                $this->creditPromoter($purchase);
            }
        });
    }

    private function paidInFull(Invoice $invoice): bool
    {
        return $invoice->amount_minor === $this->amountPaid
            && strtolower($invoice->currency) === strtolower($this->currency);
    }

    /**
     * The money arrived but is not the amount asked for, so an admin has to look at it.
     */
    private function holdForReview(Invoice $invoice): void
    {
        $invoice->update(['status' => Invoice::STATUS_NEEDS_REVIEW, 'payment_date' => now()]);

        Log::critical('Payment amount does not match the invoice; not fulfilling.', [
            'invoice' => $this->invoiceNumber,
            'expected' => [$invoice->amount_minor, $invoice->currency],
            'paid' => [$this->amountPaid, $this->currency],
        ]);
    }

    private function deliver(Invoice $invoice, ?ProvisionalData $purchase): void
    {
        $paymentRef = [
            'invoice_number' => $invoice->invoice_number,
            'provisionalData_id' => $purchase?->uniqueId,
        ];

        match ($invoice->invoice_type) {
            'cards' => app(ProcessCardsPaymentService::class)->processCardsPayment($paymentRef),
            'book' => app(ProcessBookPaymentService::class)->processBookPayment($paymentRef),
            'service' => app(ProcessServicePayment::class)->processServicePayment($paymentRef),
            'deal_service' => app(ProcessServiceDealPayment::class)->processServiceDealPayment($paymentRef),
        };
    }

    private function creditPromoter(?ProvisionalData $purchase): void
    {
        $activityId = json_decode($purchase?->metadata ?? '', true)['activity_id'] ?? null;

        if ($activityId !== null) {
            app(PromotionService::class)->creditPurchase((int) $activityId);
        }
    }
}
