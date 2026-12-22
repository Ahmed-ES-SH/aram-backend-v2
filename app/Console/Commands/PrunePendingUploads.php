<?php

namespace App\Console\Commands;

use App\Models\PendingServiceOrderFile;
use App\Services\Billing\PendingOrderFileStore;
use Illuminate\Console\Command;

/**
 * Deletes files uploaded for service orders that never went ahead. A file stays a week past
 * its expiry, so an admin who starts a tracking late still finds it.
 */
class PrunePendingUploads extends Command
{
    protected $signature = 'uploads:prune-pending {--days=7 : Days past expiry before a file is deleted}';

    protected $description = 'Delete pending service order uploads that expired and were never attached';

    public function handle(PendingOrderFileStore $store): int
    {
        $deleted = 0;

        PendingServiceOrderFile::query()
            ->whereNull('attached_at')
            ->where('expires_at', '<=', now()->subDays((int) $this->option('days')))
            ->chunkById(200, function ($files) use ($store, &$deleted) {
                foreach ($files as $file) {
                    $store->discard($file);
                    $file->delete();
                    $deleted++;
                }
            });

        $this->info("Deleted {$deleted} pending uploads.");

        return self::SUCCESS;
    }
}
