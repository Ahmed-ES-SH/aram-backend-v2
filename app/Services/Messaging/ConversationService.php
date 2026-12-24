<?php

namespace App\Services\Messaging;

use App\Models\Conversation;
use App\Models\ConversationBlock;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Support\Auth\AccountAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;

class ConversationService
{
    public const MESSAGES_PER_PAGE = 50;

    /** A participant seen within this many minutes shows as online. Tokens record activity once a minute. */
    private const ONLINE_MINUTES = 5;

    /** What one participant may see of the other; users have name and image, organizations title and logo. */
    private const PUBLIC_PARTICIPANT_FIELDS = ['id', 'name', 'image', 'title', 'logo', 'account_type'];

    protected $typeMap = [
        'user' => User::class,
        'organization' => Organization::class,
    ];

    /**
     * Store a new conversation
     */
    public function store(array $data)
    {
        $p1Type = $this->typeMap[$data['participant_one_type']];
        $p2Type = $this->typeMap[$data['participant_two_type']];

        // check existence of participants
        if (! $p1Type::find($data['participant_one_id'])) {
            throw new \Exception('Participant one not found.', 404);
        }
        if (! $p2Type::find($data['participant_two_id'])) {
            throw new \Exception('Participant two not found.', 404);
        }

        // check if conversation already exists
        $conversation = Conversation::where(function ($query) use ($data, $p1Type, $p2Type) {
            $query->where('participant_one_id', $data['participant_one_id'])
                ->where('participant_one_type', $p1Type)
                ->where('participant_two_id', $data['participant_two_id'])
                ->where('participant_two_type', $p2Type);
        })->orWhere(function ($query) use ($data, $p1Type, $p2Type) {
            $query->where('participant_one_id', $data['participant_two_id'])
                ->where('participant_one_type', $p2Type)
                ->where('participant_two_id', $data['participant_one_id'])
                ->where('participant_two_type', $p1Type);
        })->with(['participantOne', 'participantTwo'])->first();

        if ($conversation) {
            $conversation->setRelation('messages', $this->messagesPage($conversation->id)['messages']);
            $this->showPublicParticipants($conversation);

            return ['conversation' => $conversation, 'created' => false];
        }

        // create new conversation
        $conversation = Conversation::create([
            'participant_one_id' => $data['participant_one_id'],
            'participant_one_type' => $p1Type,
            'participant_two_id' => $data['participant_two_id'],
            'participant_two_type' => $p2Type,
        ]);

        $conversation->load(['participantOne', 'participantTwo']);
        $this->showPublicParticipants($conversation);

        return ['conversation' => $conversation, 'created' => true];
    }

    private function showPublicParticipants(Conversation $conversation): void
    {
        $conversation->participantOne?->setVisible(self::PUBLIC_PARTICIPANT_FIELDS);
        $conversation->participantTwo?->setVisible(self::PUBLIC_PARTICIPANT_FIELDS);
    }

    /**
     * Get a single conversation details
     */
    public function getConversation($conversationId, $participantId, $participantType)
    {
        $modelType = $this->typeMap[$participantType] ?? null;
        if (! $modelType) {
            throw new \Exception('Invalid participant type', 422);
        }

        if (! $modelType::find($participantId)) {
            throw new \Exception('Participant not found.', 404);
        }

        $conversation = Conversation::with(['participantOne', 'participantTwo'])
            ->where('id', $conversationId)
            ->where(function ($query) use ($participantId, $modelType) {
                $query->where(function ($q) use ($participantId, $modelType) {
                    $q->where('participant_one_id', $participantId)
                        ->where('participant_one_type', $modelType);
                })->orWhere(function ($q) use ($participantId, $modelType) {
                    $q->where('participant_two_id', $participantId)
                        ->where('participant_two_type', $modelType);
                });
            })
            ->first();

        if (! $conversation) {
            throw new \Exception('Conversation not found or access denied.', 404);
        }

        // Determine other participant
        $isParticipantOne = $conversation->participant_one_id == $participantId
            && $conversation->participant_one_type == $modelType;

        $otherParticipant = $isParticipantOne
            ? $conversation->participantTwo
            : $conversation->participantOne;

        $participantData = $this->formatParticipant($otherParticipant);

        $page = $this->messagesPage($conversation->id);

        $blocks = $conversation->blocks;
        $byMe = fn (ConversationBlock $block) => $block->blocker_id == $participantId
            && $block->blocker_type === array_search($modelType, $this->typeMap, true);

        return [
            'id' => $conversation->id,
            'participant' => $participantData,
            'blocked' => [
                'by_me' => $blocks->contains($byMe),
                'by_other' => $blocks->reject($byMe)->isNotEmpty(),
            ],
            'messages' => $page['messages'],
            'has_more_messages' => $page['has_more'],
        ];
    }

    /**
     * One page of a conversation's messages, oldest first: the newest $limit messages,
     * or the $limit messages just before message $beforeId when it is given.
     *
     * @return array{messages: \Illuminate\Support\Collection<int, Message>, has_more: bool}
     */
    public function messagesPage(int $conversationId, ?int $beforeId = null, int $limit = self::MESSAGES_PER_PAGE): array
    {
        $rows = Message::where('conversation_id', $conversationId)
            ->when($beforeId, fn ($query) => $query->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        return [
            'messages' => $rows->take($limit)->reverse()->values(),
            'has_more' => $rows->count() > $limit,
        ];
    }

    /**
     * Get list of conversations for a user
     */
    public function getUserConversations($participantId, $participantTypeShort)
    {
        $participantModelClass = $this->typeMap[$participantTypeShort] ?? null;
        if (! $participantModelClass) {
            throw new \Exception('Invalid participant_type', 422);
        }

        // Load conversations
        $conversations = Conversation::with('lastMessage')
            ->where(function ($q) use ($participantId, $participantModelClass) {
                $q->where(function ($q2) use ($participantId, $participantModelClass) {
                    $q2->where('participant_one_id', $participantId)
                        ->where('participant_one_type', $participantModelClass);
                })->orWhere(function ($q3) use ($participantId, $participantModelClass) {
                    $q3->where('participant_two_id', $participantId)
                        ->where('participant_two_type', $participantModelClass);
                });
            })
            ->orderByDesc('updated_at')
            ->get([
                'id',
                'participant_one_id',
                'participant_one_type',
                'participant_two_id',
                'participant_two_type',
                'updated_at',
            ]);

        // Eager load other participants efficiently
        $otherUserIds = [];
        $otherOrgIds = [];

        foreach ($conversations as $conv) {
            $isP1 = ($conv->participant_one_id == $participantId)
                && ($conv->participant_one_type === $participantModelClass);

            if ($isP1) {
                $otherId = $conv->participant_two_id;
                $otherType = $conv->participant_two_type;
            } else {
                $otherId = $conv->participant_one_id;
                $otherType = $conv->participant_one_type;
            }

            if ($otherType === User::class) {
                $otherUserIds[] = $otherId;
            } else {
                $otherOrgIds[] = $otherId;
            }
        }

        $otherUserIds = array_unique($otherUserIds);
        $otherOrgIds = array_unique($otherOrgIds);

        $usersById = ! empty($otherUserIds)
            ? User::whereIn('id', $otherUserIds)->get(['id', 'name', 'image', 'account_type'])->keyBy('id')
            : collect();

        $orgsById = ! empty($otherOrgIds)
            ? Organization::whereIn('id', $otherOrgIds)->get(['id', 'title as name', 'logo as image', 'account_type'])->keyBy('id')
            : collect();

        $unreadCounts = $this->unreadCountsBySender($conversations->pluck('id')->all(), $participantId, $participantTypeShort);

        // Format result
        $filtered = $conversations->map(function ($conv) use (
            $participantId,
            $participantModelClass,
            $usersById,
            $orgsById,
            $unreadCounts
        ) {
            $isP1 = ($conv->participant_one_id == $participantId)
                && ($conv->participant_one_type === $participantModelClass);

            $otherId = $isP1 ? $conv->participant_two_id : $conv->participant_one_id;
            $otherType = $isP1 ? $conv->participant_two_type : $conv->participant_one_type;

            $other = ($otherType === User::class)
                ? $usersById->get($otherId)
                : $orgsById->get($otherId);

            // Safer format logic
            $participantData = [
                'id' => $otherId,
                'type' => $other->account_type ?? ($otherType === User::class ? 'user' : 'organization'),
            ];

            // Both queries above select name and image, organizations through column aliases.
            if ($other) {
                $participantData['name'] = $other->name;
                $participantData['image'] = $other->image;
            }

            $otherShortType = ($otherType == Organization::class) ? 'organization' : 'user';

            $unreadCount = $unreadCounts["{$conv->id}:{$otherShortType}:{$otherId}"] ?? 0;

            // Last message
            $lastMessage = $conv->lastMessage ? [
                'id' => $conv->lastMessage->id,
                'message' => $conv->lastMessage->message,
                'message_type' => $conv->lastMessage->message_type ?? null,
                'attachment' => $conv->lastMessage->attachment ?? null,
                'sender_id' => $conv->lastMessage->sender_id,
                'sender_type' => $conv->lastMessage->sender_type ?? null,
                'created_at' => $conv->lastMessage->created_at,
            ] : null;

            return [
                'id' => $conv->id,
                'participant' => $participantData,
                'last_message' => $lastMessage,
                'unread_count' => $unreadCount,
                'updated_at' => $conv->updated_at,
            ];
        });

        return $filtered;
    }

    /**
     * Unread messages sent to one account, counted in one query for many conversations.
     *
     * @param  array<int, int>  $conversationIds
     * @return array<string, int> keyed by "conversation_id:sender_type:sender_id"
     */
    private function unreadCountsBySender(array $conversationIds, int $receiverId, string $receiverType): array
    {
        if ($conversationIds === []) {
            return [];
        }

        return Message::query()
            ->whereIn('conversation_id', $conversationIds)
            ->where('receiver_id', $receiverId)
            ->where('receiver_type', $receiverType)
            ->where('is_read', false)
            ->groupBy('conversation_id', 'sender_type', 'sender_id')
            ->selectRaw('conversation_id, sender_type, sender_id, COUNT(*) AS unread')
            ->get()
            ->mapWithKeys(fn ($row) => ["{$row->conversation_id}:{$row->sender_type}:{$row->sender_id}" => (int) $row->unread])
            ->all();
    }

    public function setActive($userId, $accountType, $conversationId)
    {
        Cache::put("participant:{$accountType}:{$userId}:active_conversation", $conversationId, now()->addMinutes(30));
    }

    public function clearActive($userId, $accountType)
    {
        Cache::forget("participant:{$accountType}:{$userId}:active_conversation");
    }

    /**
     * Block the other side of a conversation. The caller must be a participant.
     */
    public function block(Conversation $conversation, Model $account): void
    {
        $other = $conversation->otherParticipant($account);

        try {
            ConversationBlock::create([
                'conversation_id' => $conversation->id,
                'blocker_type' => AccountAccess::type($account),
                'blocker_id' => $account->getKey(),
                'blocked_type' => $other['type'],
                'blocked_id' => $other['id'],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new \Exception('User is already blocked', 400);
        }
    }

    /**
     * Lift the caller's block in a conversation.
     */
    public function unblock(Conversation $conversation, Model $account): void
    {
        $deleted = ConversationBlock::where('conversation_id', $conversation->id)->blockedBy($account)->delete();

        if (! $deleted) {
            throw new \Exception('No block record found', 404);
        }
    }

    protected function formatParticipant($participant)
    {
        if (! $participant) {
            return null;
        }

        $presence = [
            'is_signed' => $participant->is_signed,
            'is_online' => $participant->last_seen_at?->gt(now()->subMinutes(self::ONLINE_MINUTES)) ?? false,
            'last_seen_at' => $participant->last_seen_at,
        ];

        if ($participant instanceof User) {
            return [
                'id' => $participant->id,
                'name' => $participant->name,
                'image' => $participant->image,
                ...$presence,
            ];
        } elseif ($participant instanceof Organization) {
            return [
                'id' => $participant->id,
                'title' => $participant->title,
                'logo' => $participant->logo,
                ...$presence,
            ];
        }

        return null;
    }
}
