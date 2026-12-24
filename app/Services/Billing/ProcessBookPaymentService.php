<?php

namespace App\Services\Billing;

use App\Mail\AppointmentRequestedMail;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\ProvisionalData;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Messaging\NotificationService;
use App\Services\Organizations\AppointmentService;
use App\Support\Http\ApiResponse;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ProcessBookPaymentService
{
    use ApiResponse;

    protected $notificationService;

    public function __construct(NotificationService $notificationService, private readonly AppointmentService $appointments)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * The payment arrived but the booking can't be made. The money is not delivered as a
     * booking; the invoice waits for an admin to refund it.
     */
    private function holdForRefund(Invoice $invoice, ProvisionalData $provisionalData): void
    {
        $invoice->update(['status' => Invoice::STATUS_REFUND_DUE, 'payment_date' => now()]);
        $provisionalData->delete();

        Log::critical('A paid booking could not be made because its time was taken; refund it.', [
            'invoice' => $invoice->invoice_number,
        ]);
    }

    public function processBookPayment($data)
    {
        try {
            $provisionalData = ProvisionalData::where('uniqueId', $data['provisionalData_id'])->firstOrFail();
            $invoice = Invoice::where('invoice_number', $data['invoice_number'])->firstOrFail();

            if ($invoice->status == 'paid') {
                return $this->errorResponse('This invoice has already been paid.');
            }

            $data = json_decode($provisionalData->metadata, true);
            $book = $data['items'];
            Log::info($book);
            $organization = Organization::findOrFail($book['orgId']);
            // نفعل المعاملة لحماية الترحيل لو فشل شيء
            DB::beginTransaction();

            // The time was free at checkout; check again under a lock, because someone else
            // may have booked it while this buyer was paying.
            Organization::whereKey($organization->id)->lockForUpdate()->first();
            $start = Carbon::parse($book['formatDate']);
            $end = $start->copy()->addMinutes(Appointment::DEFAULT_MINUTES);

            if ($this->appointments->whyUnbookable($organization, $start, $end) !== null) {
                $this->holdForRefund($invoice, $provisionalData);
                DB::commit();

                return $this->errorResponse('The booked time was taken during payment; the invoice is held for a refund.', 409);
            }

            $appointment = Appointment::create([
                'user_id' => $book['userId'],
                'organization_id' => $book['orgId'],
                'start_time' => $start,
                'end_time' => $end,
                'price' => $book['price'],
                'user_notes' => $book['notes'],
                'status' => 'pending',
                'is_paid' => $book['is_paid'],
            ]);

            if (! $appointment) {
                throw new Exception('Failed to create appointment.');
            }

            // 4.2 Send internal notification (inside transaction)
            $notificationData = [
                'sender_type' => 'user',
                'sender_id' => $book['userId'],
                'recipient_type' => 'organization',
                'recipient_id' => $book['orgId'],
                'content' => "قام المستخدم بإرسال طلب حجز بتاريخ {$book['formatDate']}",
            ];

            $this->notificationService->sendNotification($notificationData, User::find($book['userId']));

            Mail::to($organization->email, $organization->title)
                ->send(new AppointmentRequestedMail($organization, $appointment));

            Transaction::create([
                'user_id' => $book['userId'],
                'account_type' => 'user',
                'type' => 'book',
                'direction' => 'out',
                'amount' => $invoice->total_invoice,
                'status' => 'completed',
            ]);

            Transaction::create([
                'user_id' => $book['orgId'],
                'account_type' => 'organization',
                'type' => 'book',
                'direction' => 'in',
                // The organization earns its full price, also when the buyer had a referral discount.
                'amount' => $book['price'],
                'status' => 'completed',
            ]);

            // Locked atomic increment, so two payments landing together both count.
            Wallet::lockedFor('organization', (int) $book['orgId'])
                ->increment('pending_balance', (float) $book['price']);

            $invoice->update(['status' => 'paid', 'payment_date' => now()]);

            $organization->increment('number_of_reservations');

            $provisionalData->delete();

            DB::commit();

            return $this->successResponse($appointment, 201);
        } catch (Exception $e) {
            DB::rollBack();

            return $this->errorResponse($e->getMessage(), 500);
        }
    }
}
