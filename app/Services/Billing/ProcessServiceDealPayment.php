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
use Throwable;

class ProcessServiceDealPayment
{
    use ApiResponse;

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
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
                $order = ServiceOrder::where('id', $provisionalData->service_order_id)->firstOrFail();
                $invoice = Invoice::where('invoice_number', $data['invoice_number'])
                    ->lockForUpdate()
                    ->firstOrFail();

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
                $sender = User::admins()->where('id', 1)->first();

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
