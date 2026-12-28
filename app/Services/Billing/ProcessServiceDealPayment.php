<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\ProvisionalData;
use App\Models\ServiceOrder;
use App\Models\ServicePage;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Support\Http\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessServiceDealPayment
{
    use ApiResponse;

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * The order was already paid by another invoice. Nothing is delivered twice; an admin refunds this one.
     */
    private function holdForRefund(Invoice $invoice, ProvisionalData $provisionalData, ServiceOrder $order): void
    {
        $invoice->update(['status' => Invoice::STATUS_REFUND_DUE, 'payment_date' => now()]);
        $provisionalData->delete();

        Log::critical('A service order was paid twice; refund the second payment.', [
            'invoice' => $invoice->invoice_number,
            'order' => $order->id,
        ]);
    }

    /**
     * The invoice an admin priced the order with is replaced by the one that was paid. An invoice
     * with a payment page stays: its payment can still arrive.
     */
    private function cancelUnpaidInvoiceOf(ServiceOrder $order): void
    {
        Invoice::whereKey($order->invoice_id)
            ->where('status', 'pending')
            ->whereNull('gateway_session_id')
            ->update(['status' => 'canceled']);
    }

    public function processServiceDealPayment($data)
    {
        try {
            // Runs from the payment webhook, so the payer comes from the invoice, not a request.
            $user = Invoice::where('invoice_number', $data['invoice_number'])->firstOrFail()->payer();
            $notificationData = null;
            $sender = null;

            DB::transaction(function () use ($data, $user, &$notificationData, &$sender) {
                $provisionalData = ProvisionalData::where('uniqueId', $data['provisionalData_id'])
                    ->firstOrFail();

                $decodedMetadata = json_decode($provisionalData['metadata'], true);
                $service_id = $decodedMetadata['items']['id'];

                $service = ServicePage::where('id', $service_id)->firstOrFail();
                // Every payment locks its invoice first and the order second, so two can't deadlock.
                $invoice = Invoice::where('invoice_number', $data['invoice_number'])
                    ->lockForUpdate()
                    ->firstOrFail();
                $order = ServiceOrder::whereKey($provisionalData->service_order_id)->lockForUpdate()->firstOrFail();

                // The buyer may have paid from two open payment pages. Only the locked row is current.
                if ($order->payment_status === 'paid') {
                    $this->holdForRefund($invoice, $provisionalData, $order);

                    return;
                }

                $this->cancelUnpaidInvoiceOf($order);

                $order->update([
                    'payment_status' => 'paid',
                    'deal_status' => 'approved',
                    'invoice_id' => $invoice->id,
                    'subscription_status' => $service->type === 'one_time' ? null : 'active',
                    'subscription_start_time' => now(),
                    'subscription_end_time' => $service->type === 'one_time' ? null : now()->addDays(30),
                ]);

                // The tracking was made when the order was placed; files uploaded since then waited for the payment.
                $tracking = $order->tracking()->oldest('id')->first();
                if ($tracking) {
                    app(PendingOrderFileStore::class)->attachTo($tracking);
                }

                $service->increment('orders_count');

                $invoice->update([
                    'status' => 'paid',
                    'payment_date' => now(),
                ]);

                Transaction::create([
                    'user_id' => $user->id,
                    'account_type' => $user->account_type,
                    'type' => 'purchase',
                    'direction' => 'out',
                    'amount' => $invoice->total_invoice,
                    'status' => 'completed',
                ]);

                $provisionalData->delete();

                // Prepare notification data for afterCommit
                $allAdminIds = User::admins()->pluck('id')->toArray();
                $sender = User::notificationSender();

                $notificationData = [
                    'user_ids' => $allAdminIds,
                    'sender_type' => 'user',
                    'content' => 'تم اتمام عملية الدفع الخاصة بالطلب ذو الرقم '.$invoice->invoice_number.'والذى يتعلق بالخدمه'.$service->slug,
                ];

                $this->notificationService->sendMultipleNotifications($notificationData, $sender);
            });

            return $this->successResponse('Service Deal Payment Processed Successfully.');
        } catch (Throwable $th) {
            return $this->errorResponse($th->getMessage(), 500);
        }
    }
}
