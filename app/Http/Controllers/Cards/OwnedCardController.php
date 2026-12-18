<?php

namespace App\Http\Controllers\Cards;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OwnedCard;
use App\Models\User;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Http\Request;

class OwnedCardController extends Controller
{
    use ApiResponse;

    public function getAccountCards(Request $request)
    {
        try {
            $request->validate([
                'owner_id' => 'required|integer',
                'owner_type' => 'required|in:user,organization',
            ]);

            // Only the owner, or an admin, may see an account's cards: each row can hold
            // the card number and its security code.
            if (! AccountAccess::canManage($request->user(), $request->owner_type, $request->owner_id)) {
                return $this->errorResponse('You can only view your own cards.', 403);
            }

            // ✅ Load owner info properly
            $owner = $request->owner_type === 'user'
                ? User::select('id', 'name', 'image', 'email')->find($request->owner_id)
                : Organization::select('id', 'title', 'logo', 'email')->find($request->owner_id);

            if (! $owner) {
                return $this->errorResponse('Owner not found', 404);
            }

            // ✅ Load cards with pagination
            $cards = OwnedCard::where('owner_id', $request->owner_id)
                ->where('owner_type', $request->owner_type)->with('card:id,title,image')
                ->paginate(12);

            if ($cards->total() === 0) {
                return $this->noContentResponse();
            }

            $data = [
                'cards' => $cards->items(),
                'owner' => $owner,
            ];

            // ✅ Include owner in the response payload
            return response()->json([
                'data' => $data,
                'pagination' => [
                    'current_page' => $cards->currentPage(),
                    'per_page' => $cards->perPage(),
                    'total' => $cards->total(),
                    'last_page' => $cards->lastPage(),
                ],
            ], 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }
}
