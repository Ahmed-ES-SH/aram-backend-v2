<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Support\Auth\AccountAccess;
use Illuminate\Http\Request;
use Pusher\Pusher;

class PusherAuthController extends Controller
{
    /**
     * Sign a Pusher private-channel subscription for the caller.
     *
     * Pusher's client library calls this with socket_id and channel_name. The caller may join
     * private-conversation.{id} for a conversation they are part of, and
     * private-account.{type}.{id} or private-notifications.{type}.{id} for their own account.
     */
    public function __invoke(Request $request, Pusher $pusher)
    {
        $data = $request->validate([
            'socket_id' => 'required|string',
            'channel_name' => 'required|string',
        ]);

        if (! $this->canJoin($request->user(), $data['channel_name'])) {
            return response()->json(['message' => 'You cannot subscribe to this channel.'], 403);
        }

        return response($pusher->authorizeChannel($data['channel_name'], $data['socket_id']))
            ->header('Content-Type', 'application/json');
    }

    private function canJoin(mixed $account, string $channel): bool
    {
        if (preg_match('/^private-conversation\.(\d+)$/', $channel, $match)) {
            return (bool) Conversation::find($match[1])?->hasParticipant($account);
        }

        if (preg_match('/^private-(?:account|notifications)\.(user|organization)\.(\d+)$/', $channel, $match)) {
            return AccountAccess::owns($account, $match[1], (int) $match[2]);
        }

        return false;
    }
}
