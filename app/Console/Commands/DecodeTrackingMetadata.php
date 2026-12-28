<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repairs trackings saved before SVC-111 was fixed: metadata sent as a JSON string was stored as
 * one text instead of an object. Safe to run again: repaired rows no longer match.
 */
class DecodeTrackingMetadata extends Command
{
    protected $signature = 'trackings:decode-metadata {--dry-run : List the trackings without changing anything}';

    protected $description = 'Turn service tracking metadata stored as JSON text into an object';

    public function handle(): int
    {
        $decoded = DB::table('service_trackings')
            ->whereRaw("JSON_TYPE(metadata) = 'STRING'")
            ->pluck('metadata', 'id')
            ->map(fn (string $metadata) => json_decode(json_decode($metadata), true));

        // Text that is no JSON object or list cannot be turned into one, so it is only listed.
        [$repairable, $plainText] = $decoded->partition(fn (mixed $metadata) => is_array($metadata));

        if (! $this->option('dry-run')) {
            $repairable->each(fn (array $metadata, int $id) => DB::table('service_trackings')
                ->where('id', $id)
                ->update(['metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE)]));
        }

        $verb = $this->option('dry-run') ? 'would be' : 'were';
        $this->info("{$repairable->count()} trackings {$verb} repaired: ".($repairable->keys()->implode(', ') ?: 'none'));
        $this->info('Plain text, left as it is: '.($plainText->keys()->implode(', ') ?: 'none'));

        return self::SUCCESS;
    }
}
