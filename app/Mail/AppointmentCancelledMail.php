<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the other side of an appointment that it was cancelled.
 */
class AppointmentCancelledMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $recipient_type  'user' or 'organization': who reads the mail. The view
     *                                  reads this name, so it stays snake_case.
     */
    public function __construct(
        public Organization $organization,
        public ?User $user,
        public Appointment $appointment,
        public string $recipient_type,
    ) {}

    public function build()
    {
        return $this->subject('إلغاء الحجز - منصة آرام الخليج المحدودة')
            ->view('emails.cancel_appointment');
    }
}
