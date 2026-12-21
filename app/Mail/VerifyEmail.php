<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class VerifyEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $user;

    public $url;

    /**
     * @param  string  $token  the plain token from EmailVerificationTokenService::issue(); only its hash is stored
     */
    public function __construct($user, string $token)
    {
        $this->user = $user;
        // account_type tells the link whether to look up a user or an organization.
        $this->url = route('email-verification.verify', [
            'id' => $user->id,
            'token' => $token,
            'account_type' => $user->account_type,
        ]);
    }

    public function build()
    {
        return $this->subject('تفعيل الحساب الخاص بك . ')
            ->view('emails.verify-email')
            ->with([
                'url' => $this->url,
                'user' => $this->user,
            ]);
    }
}
