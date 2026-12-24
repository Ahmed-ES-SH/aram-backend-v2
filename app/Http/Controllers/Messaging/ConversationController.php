<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\BlockUserRequest;
use App\Http\Requests\Messaging\GetConversationRequest;
use App\Http\Requests\Messaging\ListConversationMessagesRequest;
use App\Http\Requests\Messaging\SetActiveConversationRequest;
use App\Http\Requests\Messaging\StoreConversationRequest;
use App\Models\Conversation;
use App\Services\Messaging\ConversationService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    use ApiResponse;

    public function __construct(private ConversationService $conversations) {}

    /**
     * List the caller's conversations, most recently active first.
     *
     * Each item has the other participant, the last message and the unread count.
     * An admin may pass participant_id and participant_type to list another account's.
     */
    public function index(Request $request)
    {
        $account = $request->user();
        $participantId = (int) ($request->input('participant_id') ?: $account->id);
        $participantType = $request->input('participant_type') ?: AccountAccess::type($account);

        if (! AccountAccess::canManage($account, $participantType, $participantId)) {
            return $this->errorResponse('You can only list your own conversations.', 403);
        }

        return $this->run(function () use ($participantId, $participantType) {
            $list = $this->conversations->getUserConversations($participantId, $participantType);

            return $list->isEmpty() ? $this->noContentResponse() : $this->successResponse($list, 200);
        });
    }

    /**
     * Start a conversation, or return the existing one between the same two accounts.
     *
     * The caller must be one of the two participants.
     */
    public function store(StoreConversationRequest $request)
    {
        return $this->run(function () use ($request) {
            $result = $this->conversations->store($request->validated());
            $message = $result['created'] ? 'Conversation created successfully.' : 'Conversation already exists.';

            return $this->successResponse($result['conversation'], 201, $message);
        });
    }

    /**
     * Show a conversation with its newest messages and the other participant.
     *
     * `messages` holds the newest 50 messages, oldest first. When `has_more_messages` is true,
     * load older ones from GET /api/conversations/{conversation}/messages with before_id.
     * Answers 404 when the caller is not a participant.
     */
    public function show(Request $request, Conversation $conversation)
    {
        $account = $request->user();

        return $this->showFor($conversation->id, $account->id, AccountAccess::type($account));
    }

    /**
     * List a page of a conversation's messages, oldest first.
     *
     * Without before_id it returns the newest messages. To load older ones, pass the id of the
     * oldest message you have as before_id. `has_more` says whether older messages remain.
     */
    public function messages(ListConversationMessagesRequest $request, Conversation $conversation)
    {
        if (! $conversation->hasParticipant($request->user())) {
            return $this->notParticipant();
        }

        $page = $this->conversations->messagesPage(
            $conversation->id,
            $request->integer('before_id') ?: null,
            $request->integer('limit') ?: ConversationService::MESSAGES_PER_PAGE,
        );

        return response()->json(['data' => $page['messages'], 'has_more' => $page['has_more']]);
    }

    /**
     * Deprecated shape of show(): the conversation and the participant come in the query.
     */
    public function showLegacy(GetConversationRequest $request)
    {
        return $this->showFor((int) $request->conversation_id, (int) $request->participant_id, $request->participant_type);
    }

    /**
     * Mark a conversation as the one the caller has open.
     *
     * While it is open, new messages in it don't send the caller an unread-count update.
     * Answers 404 when the caller is not a participant.
     */
    public function setActive(SetActiveConversationRequest $request)
    {
        $account = $request->user();

        if (! Conversation::findOrFail($request->conversation_id)->hasParticipant($account)) {
            return $this->notParticipant();
        }

        $this->conversations->setActive($account->id, $account->account_type, $request->conversation_id);

        return response()->json([
            'message' => 'Conversation marked as active',
            'participant' => ['id' => $account->id, 'type' => $account->account_type],
            'conversation_id' => $request->conversation_id,
        ]);
    }

    /**
     * Clear the conversation the caller has open.
     */
    public function clearActive(Request $request)
    {
        $account = $request->user();
        $this->conversations->clearActive($account->id, $account->account_type);

        return response()->json([
            'message' => 'Active conversation cleared',
            'participant' => ['id' => $account->id, 'type' => $account->account_type],
        ]);
    }

    /**
     * Block the other side of a conversation the caller is part of: a user or an organization.
     *
     * blocked_user is optional; when sent it must be the other participant's id.
     */
    public function block(BlockUserRequest $request, Conversation $conversation)
    {
        if ($refusal = $this->refuseBlockRequest($request, $conversation)) {
            return $refusal;
        }

        return $this->run(function () use ($request, $conversation) {
            $this->conversations->block($conversation, $request->user());

            return $this->successResponse('User has been blocked successfully', 200);
        });
    }

    /**
     * Lift the caller's block in a conversation.
     *
     * blocked_user is optional; when sent it must be the other participant's id.
     */
    public function unblock(BlockUserRequest $request, Conversation $conversation)
    {
        if ($refusal = $this->refuseBlockRequest($request, $conversation)) {
            return $refusal;
        }

        return $this->run(function () use ($request, $conversation) {
            $this->conversations->unblock($conversation, $request->user());

            return $this->successResponse('User has been unblocked successfully', 200);
        });
    }

    private function refuseBlockRequest(BlockUserRequest $request, Conversation $conversation)
    {
        $other = $conversation->otherParticipant($request->user());

        if (! $other) {
            return $this->notParticipant();
        }

        if ($request->filled('blocked_user') && (int) $request->blocked_user !== $other['id']) {
            return $this->errorResponse('blocked_user must be the other participant of this conversation.', 422);
        }

        return null;
    }

    private function showFor(int $conversationId, int $participantId, string $participantType)
    {
        return $this->run(fn () => $this->successResponse(
            $this->conversations->getConversation($conversationId, $participantId, $participantType),
            200
        ));
    }

    /**
     * The conversation service signals 4xx answers with an exception code.
     */
    private function run(callable $action)
    {
        try {
            return $action();
        } catch (Exception $e) {
            $code = (int) $e->getCode();

            return $this->errorResponse($e->getMessage(), $code >= 400 && $code < 600 ? $code : 500);
        }
    }

    /**
     * The same answer as for a conversation that does not exist, so ids can't be probed.
     */
    private function notParticipant()
    {
        return $this->errorResponse(__('messaging.conversation_not_found'), 404);
    }
}
