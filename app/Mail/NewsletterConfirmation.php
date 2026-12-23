<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Asks the owner of an address to confirm a newsletter sign-up, so nobody can sign up
 * someone else's address.
 */
class NewsletterConfirmation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $confirmUrl) {}

    public function build()
    {
        return $this->subject('تأكيد الاشتراك في النشرة البريدية')
            ->view('emails.newsletter-confirmation')
            ->with(['confirmUrl' => $this->confirmUrl]);
    }
}
