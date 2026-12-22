<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to an account's old address when its email changes, so the owner hears about a
 * change they did not make.
 */
class EmailChangedNotice extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $newEmail) {}

    public function build()
    {
        return $this->subject('تم تغيير البريد الإلكتروني لحسابك')
            ->view('emails.email-changed')
            ->with(['newEmail' => $this->newEmail]);
    }
}
