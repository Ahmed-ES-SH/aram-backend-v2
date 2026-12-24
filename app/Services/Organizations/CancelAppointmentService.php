<?php

namespace App\Services\Organizations;

use App\Mail\AppointmentCancelledMail;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Support\Auth\AccountAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CancelAppointmentService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Cancels a booking for one of its two parties, and tells the other by notification and mail.
     *
     * @return bool false when the booking is no longer pending or confirmed, or is a time the organization blocked
     */
    public function cancel(Appointment $appointment, User|Organization $canceller): bool
    {
        return DB::transaction(function () use ($appointment, $canceller) {
            // Locked, so the organization's answer and a cancellation cannot both go through.
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($appointment->status, Appointment::OPEN_STATUSES, true)) {
                return false;
            }

            $appointment->update([
                'status' => $canceller instanceof User ? 'cancelled_by_user' : 'cancelled_by_org',
                'cancelled_at' => now(),
            ]);

            $this->tellOtherParty($appointment, $canceller);

            return true;
        });
    }

    private function tellOtherParty(Appointment $appointment, User|Organization $canceller): void
    {
        $recipient = $canceller instanceof User ? $appointment->organization : $appointment->user;
        $recipientType = (string) AccountAccess::type($recipient);
        $time = $appointment->start_time->format('Y-m-d H:i');

        $this->notifications->sendNotification([
            'sender_type' => AccountAccess::type($canceller),
            'sender_id' => $canceller->id,
            'recipient_type' => $recipientType,
            'recipient_id' => $recipient->id,
            'content' => $canceller instanceof User
                ? "قام المستخدم {$canceller->name} بإلغاء الحجز بتاريخ {$time}"
                : "قام المركز {$canceller->title} بإلغاء الحجز بتاريخ {$time}",
        ], $canceller);

        Mail::to($recipient->email)
            ->send(new AppointmentCancelledMail($appointment->organization, $appointment->user, $appointment, $recipientType));
    }
}
