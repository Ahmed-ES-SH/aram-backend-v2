<?php

namespace App\Services\Auth;

use App\Mail\SendOTPCode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * One-time codes that let a user reset a forgotten password. A code is mailed to
 * the user, lives for a few minutes, and is deleted once the password changes.
 */
class PasswordResetCodeService
{
    private const LIFETIME_MINUTES = 5;

    private const LENGTH = 5;

    /**
     * Stores a new code for the email, replacing any earlier one, and mails it.
     */
    public function send(string $email): void
    {
        $code = $this->generate();

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            // Stored hashed, like a password, so a database leak does not reveal live codes.
            ['token' => Hash::make($code), 'created_at' => Carbon::now()],
        );

        Mail::to($email)->send(new SendOTPCode($code));
    }

    public function status(string $email, string $code): PasswordResetCodeStatus
    {
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if ($record === null || ! Hash::check($code, $record->token)) {
            return PasswordResetCodeStatus::Invalid;
        }

        $expired = Carbon::parse($record->created_at)->addMinutes(self::LIFETIME_MINUTES)->isPast();

        return $expired ? PasswordResetCodeStatus::Expired : PasswordResetCodeStatus::Valid;
    }

    /**
     * Sets the new password and deletes the code so it cannot be used again. The new
     * password signs the user out on every device (HasDeviceSessions).
     * Returns false, and changes nothing, when the code is wrong or expired.
     */
    public function resetPassword(string $email, string $code, string $password): bool
    {
        if ($this->status($email, $code) !== PasswordResetCodeStatus::Valid) {
            return false;
        }

        // The `hashed` cast on User::$password hashes the new value on save.
        User::where('email', $email)->firstOrFail()->update(['password' => $password]);

        DB::table('password_reset_tokens')->where('email', $email)->delete();

        return true;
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
