<?php

namespace App\Console\Commands;

use App\Models\Offer;
use App\Models\Organization;
use Illuminate\Console\Command;

/**
 * Lists rows that ORG-101 and ORG-103 may have left behind, for an admin to correct in the
 * dashboard: offers that a sign-up may have given a use limit or count, and opening hours that
 * are not a time such as 09:00.
 */
class ReportSuspectOrganizationData extends Command
{
    protected $signature = 'organizations:report-suspect-data';

    protected $description = 'List sign-up offers with a use limit or count, and opening hours that are not HH:MM; changes nothing';

    public function handle(): int
    {
        // An offer from a sign-up is saved in the same transaction as its organization.
        $offers = Offer::query()
            ->join('organizations', 'organizations.id', '=', 'offers.organization_id')
            ->whereRaw('ABS(TIMESTAMPDIFF(SECOND, organizations.created_at, offers.created_at)) <= 5')
            ->where(fn ($query) => $query->whereNotNull('offers.usage_limit')->orWhere('offers.number_of_uses', '>', 0))
            ->get(['offers.id', 'offers.organization_id', 'offers.usage_limit', 'offers.number_of_uses']);
        $this->info("{$offers->count()} offers may have got their use limit or count from a sign-up.");
        $this->table(['Offer', 'Organization', 'Use limit', 'Uses'], $offers->toArray());

        $organizations = Organization::query()
            ->where('open_at', 'not regexp', '^([01][0-9]|2[0-3]):[0-5][0-9]$')
            ->orWhere('close_at', 'not regexp', '^([01][0-9]|2[0-3]):[0-5][0-9]$')
            ->get(['id', 'open_at', 'close_at']);
        $this->info("{$organizations->count()} organizations have opening hours in another form than HH:MM.");
        $this->table(['Organization', 'Opens', 'Closes'], $organizations->map->only(['id', 'open_at', 'close_at']));

        return self::SUCCESS;
    }
}
