<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells an organization that a user booked an appointment with it.
 */
class AppointmentRequestedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Organization $organization,
        public Appointment $appointment,
    ) {}

    public function build()
    {
        return $this->subject('New Appointment Request')
            ->view('emails.new_appointment');
    }
}
