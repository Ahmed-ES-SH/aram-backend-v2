<?php

namespace App\Services\Auth;

use App\Mail\SendOTPCode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * One-time codes that let a user or an organization reset a forgotten password. A code is
 * mailed to the account, lives for a few minutes, and is deleted once the password changes.
 */
class PasswordResetCodeService
{
    private const LIFETIME_MINUTES = 5;

    public const LENGTH = 6;

    /**
     * Wrong guesses a code survives. The next wrong guess deletes it, so guessing has to
     * start over with a new code.
     */
    private const MAX_ATTEMPTS = 5;

    /**
     * Mails a new code, replacing any earlier one, when an account has this email, and does
     * nothing otherwise. The caller answers the same either way.
     */
    public function send(string $email): void
    {
        if (AccountLoginService::accountByEmail($email) === null) {
            return;
        }

        $code = $this->generate();

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            // Stored hashed, like a password, so a database leak does not reveal live codes.
            ['token' => Hash::make($code), 'attempts' => 0, 'created_at' => Carbon::now()],
        );

        Mail::to($email)->send(new SendOTPCode($code));
    }

    public function status(string $email, string $code): PasswordResetCodeStatus
    {
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if ($record === null) {
            return PasswordResetCodeStatus::Invalid;
        }

        if (! Hash::check($code, $record->token)) {
            $this->countWrongGuess($email, (int) $record->attempts);

            return PasswordResetCodeStatus::Invalid;
        }

        $expired = Carbon::parse($record->created_at)->addMinutes(self::LIFETIME_MINUTES)->isPast();

        return $expired ? PasswordResetCodeStatus::Expired : PasswordResetCodeStatus::Valid;
    }

    /**
     * Sets the new password and deletes the code so it cannot be used again. The new
     * password signs the account out on every device (HasDeviceSessions).
     * Returns false, and changes nothing, when the code is wrong or expired, or the account is gone.
     */
    public function resetPassword(string $email, string $code, string $password): bool
    {
        if ($this->status($email, $code) !== PasswordResetCodeStatus::Valid) {
            return false;
        }

        $account = AccountLoginService::accountByEmail($email);

        if ($account === null) {
            return false;
        }

        // The `hashed` cast on User::$password hashes the new value on save. Organization has no such cast.
        $account->update(['password' => $account instanceof User ? $password : Hash::make($password)]);

        DB::table('password_reset_tokens')->where('email', $email)->delete();

        return true;
    }

    private function countWrongGuess(string $email, int $attemptsBefore): void
    {
        $codes = DB::table('password_reset_tokens')->where('email', $email);

        if ($attemptsBefore + 1 >= self::MAX_ATTEMPTS) {
            $codes->delete();

            return;
        }

        $codes->increment('attempts');
    }

    private function generate(): string
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= random_int(0, 9);
        }

        return $code;
    }
}
