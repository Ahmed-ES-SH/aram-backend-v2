<?php

use Illuminate\Contracts\Queue\ShouldQueue;

// Mail goes out from the queue worker, so a slow or failing mail server never holds up a request.
arch('every mailable is queued')
    ->expect('App\Mail')
    ->toImplement(ShouldQueue::class);
