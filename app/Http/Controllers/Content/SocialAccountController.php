<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\UpdateSocialAccountsRequest;
use App\Models\SocialAccount;
use App\Support\Http\ApiResponse;

class SocialAccountController extends Controller
{
    use ApiResponse;

    /**
     * Show the site's social and contact accounts.
     *
     * @unauthenticated
     */
    public function getAccounts()
    {
        $accounts = SocialAccount::findOrFail(1);

        return $this->successResponse($accounts, 200);
    }

    /**
     * Show the site's WhatsApp number.
     *
     * @unauthenticated
     */
    public function getWhatsappNumber()
    {
        return $this->successResponse(SocialAccount::select('whatsapp_number')->findOrFail(1));
    }

    /**
     * Update the site's social and contact accounts.
     *
     * Admin only.
     */
    public function update(UpdateSocialAccountsRequest $request)
    {
        $data = $request->validated();
        $accounts = SocialAccount::findOrFail(1);
        $accounts->update($data);

        return $this->successResponse($accounts, 200);
    }
}
