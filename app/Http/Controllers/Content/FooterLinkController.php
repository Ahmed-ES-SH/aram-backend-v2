<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreFooterListLinkRequest;
use App\Models\FooterLink;
use App\Models\FooterList;
use App\Support\Http\ApiResponse;

class FooterLinkController extends Controller
{
    use ApiResponse;

    /**
     * Add a footer link.
     *
     * Admin only.
     */
    public function store(StoreFooterListLinkRequest $request)
    {
        $data = $request->validated();
        $link = FooterLink::create($data);

        return $this->successResponse($link, 201);
    }

    /**
     * List the footer lists with their links.
     *
     * @unauthenticated
     */
    public function getLinksByList()
    {
        $lists = FooterList::with('links')->get();

        return $this->successResponse($lists, 200);
    }

    /**
     * Show one footer link.
     *
     * Admin only.
     */
    public function show($linkId)
    {
        $link = FooterLink::findOrFail($linkId);

        return $this->successResponse($link, 200);
    }

    /**
     * Update a footer link.
     *
     * Admin only.
     */
    public function update(StoreFooterListLinkRequest $request, $linkId)
    {
        $data = $request->validated();
        $link = FooterLink::findOrFail($linkId);
        $link->update($data);

        return $this->successResponse($link, 200);
    }

    /**
     * Delete a footer link.
     *
     * Admin only.
     */
    public function destroy($linkId)
    {
        $link = FooterLink::findOrFail($linkId);
        $link->delete();

        return $this->successResponse($link, 200);
    }
}
