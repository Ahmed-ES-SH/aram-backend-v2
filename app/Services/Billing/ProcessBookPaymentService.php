<?php

namespace App\Services\Billing;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\ProvisionalData;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Messaging\NotificationService;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ProcessBookPaymentService
{
    use ApiResponse;

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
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

            $appointment = Appointment::create([
                'user_id' => $book['userId'],
                'organization_id' => $book['orgId'],
                'start_time' => $book['formatDate'],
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

            Mail::send('emails.new_appointment', [
                'organization' => $organization,
                'appointment' => $appointment,
            ], function ($message) use ($organization) {
                $message->to($organization->email, $organization->title)
                    ->subject('New Appointment Request');
            });

            Transaction::create([
                'user_id' => $book['userId'],
                'account_type' => 'user',
                'type' => 'book',
                'direction' => 'out',
                'amount' => $book['price'],
                'status' => 'completed',
            ]);

            Transaction::create([
                'user_id' => $book['orgId'],
                'account_type' => 'organization',
                'type' => 'book',
                'direction' => 'in',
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
