<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\AccountLoginService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Lists organizations that cannot sign in with the email or phone they registered, from before
 * AUTH-101 and AUTH-103 were fixed. It never deletes an account: an admin settles shared emails.
 */
class ReportSignInProblems extends Command
{
    protected $signature = 'accounts:report-sign-in-problems {--fix-phones : Remove spaces and dashes from a phone when that makes it valid and nobody else has it}';

    protected $description = 'List organizations whose email a user also has, or whose phone cannot sign in';

    public function handle(): int
    {
        $sharedEmails = Organization::whereIn('email', User::select('email'))->get(['id', 'email']);
        $this->info("{$sharedEmails->count()} organizations share their email with a user, who signs in instead.");
        $this->table(['Organization', 'Email'], $sharedEmails->map(fn (Organization $organization) => [$organization->id, $organization->email]));

        $phones = $this->organizationsWithUnusablePhone();
        $this->info("{$phones->count()} organizations have a phone that cannot sign in.");
        $this->table(['Organization', 'Phone', 'Result'], $phones->map(
            fn (Organization $organization) => [$organization->id, $organization->phone_number, $this->settlePhone($organization)]
        ));

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Organization>
     */
    private function organizationsWithUnusablePhone(): Collection
    {
        return Organization::whereNotNull('phone_number')
            ->get(['id', 'phone_number'])
            ->reject(fn (Organization $organization) => $this->canSignIn($organization->phone_number))
            ->values();
    }

    private function settlePhone(Organization $organization): string
    {
        $cleaned = str_replace([' ', '-'], '', $organization->phone_number);

        if (! $this->canSignIn($cleaned) || $this->isTaken($cleaned)) {
            return 'fix by hand';
        }

        if (! $this->option('fix-phones')) {
            return "can become {$cleaned}";
        }

        $organization->update(['phone_number' => $cleaned]);

        return "changed to {$cleaned}";
    }

    private function canSignIn(string $phone): bool
    {
        return preg_match(AccountLoginService::PHONE_PATTERN, $phone) === 1;
    }

    private function isTaken(string $phone): bool
    {
        return Organization::where('phone_number', $phone)->exists() || User::where('phone', $phone)->exists();
    }
}
