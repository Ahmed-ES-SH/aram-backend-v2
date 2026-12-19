<?php

namespace Tests;

use App\Events\Messaging\MessageSent;
use App\Events\Messaging\NotificationSent;
use App\Events\Messaging\UnreadMessageUpdated;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Event;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Live chat and notification events are recorded, not sent, so tests stay off the network.
        // Assert on them with Event::assertDispatched().
        Event::fake([MessageSent::class, UnreadMessageUpdated::class, NotificationSent::class]);
    }
}
