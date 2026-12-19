<?php

namespace App\Events\Messaging\Concerns;

/**
 * Queue settings shared by the live chat and notification events.
 *
 * They go to their own queue so a slow job on the default queue never delays a chat message;
 * workers list it first: `queue:work --queue=broadcasts,default`.
 */
trait UsesBroadcastQueue
{
    public int $tries = 3;

    /** @var list<int> seconds to wait before each retry */
    public array $backoff = [1, 5];

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }
}
