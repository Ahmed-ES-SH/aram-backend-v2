<?php

namespace App\Http\Controllers\Cards;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cards\ListOwnedCardsRequest;
use App\Http\Resources\Cards\OwnedCardResource;
use App\Models\Organization;
use App\Models\OwnedCard;
use App\Models\User;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Cards that a user or an organization has bought.
 */
class OwnedCardController extends Controller
{
    use ApiResponse;

    /**
     * List the cards an account owns, 12 per page, with the owner's public details.
     *
     * `card_number` shows only the last four digits, and the security code is never returned.
     * Answers 404 with an empty body when the account owns no cards.
     */
    public function index(ListOwnedCardsRequest $request): JsonResponse
    {
        ['owner_id' => $ownerId, 'owner_type' => $ownerType] = $request->validated();

        $owner = $ownerType === 'user'
            ? User::select('id', 'name', 'image', 'email')->find($ownerId)
            : Organization::select('id', 'title', 'logo', 'email')->find($ownerId);

        if (! $owner) {
            return $this->errorResponse('Owner not found', 404);
        }

        $cards = OwnedCard::where('owner_id', $ownerId)
            ->where('owner_type', $ownerType)
            ->with('card:id,title,image')
            ->paginate(12);

        if ($cards->total() === 0) {
            return $this->noContentResponse();
        }

        // This response puts the owner beside the cards, so it can't use paginationResponse().
        return response()->json([
            'data' => [
                'cards' => OwnedCardResource::collection($cards->items()),
                'owner' => $owner,
            ],
            'pagination' => [
                'current_page' => $cards->currentPage(),
                'per_page' => $cards->perPage(),
                'total' => $cards->total(),
                'last_page' => $cards->lastPage(),
            ],
        ]);
    }
}
