<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a user that an organization confirmed or rejected their appointment.
 */
class AppointmentResponseMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  string  $status  'confirmed' or 'rejected'
     */
    public function __construct(
        public Organization $organization,
        public Appointment $appointment,
        public string $status,
    ) {}

    public function build()
    {
        $subject = $this->status === 'confirmed'
            ? 'Your Appointment Has Been Confirmed'
            : 'Your Appointment Has Been Rejected';

        return $this->subject($subject)
            ->view('emails.appointment_response');
    }
}
