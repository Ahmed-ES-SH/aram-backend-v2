<?php

namespace App\Models\Concerns;

use App\Mail\EmailChangedNotice;
use App\Mail\VerifyEmail;
use App\Services\Auth\EmailVerificationTokenService;
use Illuminate\Support\Facades\Mail;

/**
 * For accounts that verify their email: changing the email, by any route, makes the account
 * unverified again, mails a verification link to the new address and a notice to the old one.
 * Nobody has proved they own the new address yet, and the old owner should hear about it.
 * Changing only the case of the letters keeps the same address, so it changes nothing here.
 */
trait ReverifiesChangedEmail
{
    public static function bootReverifiesChangedEmail(): void
    {
        static::updating(function (self $account) {
            if ($account->hasNewEmail()) {
                $account->email_verified_at = null;

                if (array_key_exists('email_verified', $account->getAttributes())) {
                    $account->email_verified = false;
                }
            }
        });

        static::updated(function (self $account) {
            if (! $account->hasNewEmail()) {
                return;
            }

            $oldEmail = (string) $account->getOriginal('email');
            // Issuing saves the account again before this save has finished, so its model
            // events would see the email as changed once more and start over.
            $token = static::withoutEvents(fn () => app(EmailVerificationTokenService::class)->issue($account));

            Mail::to($account->email)->send(new VerifyEmail($account, $token));

            if ($oldEmail !== '') {
                Mail::to($oldEmail)->send(new EmailChangedNotice($account->email));
            }
        });
    }

    /** Call it before the save has finished: afterwards the original is the new email. */
    private function hasNewEmail(): bool
    {
        return strcasecmp((string) $this->email, (string) $this->getOriginal('email')) !== 0;
    }
}
