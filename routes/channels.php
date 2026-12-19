<?php

use App\Models\Conversation;
use App\Support\Auth\AccountAccess;
use Illuminate\Support\Facades\Broadcast;

// Who may listen on each private channel. $account is the owner of the Sanctum token:
// a User or an Organization. Any channel not listed here is refused.
// Ids must be plain digits, so "5abc" is not read as 5 and gives no second name for a channel.

Broadcast::channel('conversation.{conversationId}', fn ($account, string $conversationId): bool => ctype_digit($conversationId)
    && (bool) Conversation::find($conversationId)?->hasParticipant($account));

Broadcast::channel('account.{type}.{id}', fn ($account, string $type, string $id): bool => ctype_digit($id)
    && AccountAccess::owns($account, $type, $id));

Broadcast::channel('notifications.{type}.{id}', fn ($account, string $type, string $id): bool => ctype_digit($id)
    && AccountAccess::owns($account, $type, $id));
