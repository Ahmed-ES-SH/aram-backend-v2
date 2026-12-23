<?php

namespace App\Mail;

use App\Models\Newsletter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class NewsletterMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $newsletter;

    public function __construct(Newsletter $newsletter, public readonly string $unsubscribeUrl)
    {
        $this->newsletter = $newsletter;
    }

    public function build()
    {
        return $this->subject($this->newsletter->subject)
            ->view('emails.newsletter')
            ->with(['unsubscribeUrl' => $this->unsubscribeUrl]);
    }

    /**
     * One-click unsubscribe (RFC 8058), shown by mail apps beside the sender.
     */
    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
