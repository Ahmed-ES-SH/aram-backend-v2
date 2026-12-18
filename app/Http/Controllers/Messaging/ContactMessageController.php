<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\StoreContactMessageRequest;
use App\Http\Requests\Messaging\UpdateContactMessageRequest;
use App\Models\ContactMessage;
use App\Support\Http\ApiResponse;

class ContactMessageController extends Controller
{
    use ApiResponse;

    /**
     * List contact-form messages, newest first, 30 a page.
     */
    public function index()
    {
        $messages = ContactMessage::latest()->paginate(30);

        return $messages->isEmpty() ? $this->noContentResponse() : $this->paginationResponse($messages, 200);
    }

    /**
     * Send a message through the site's contact form.
     *
     * @unauthenticated
     */
    public function store(StoreContactMessageRequest $request)
    {
        return $this->successResponse(ContactMessage::create($request->validated()), 201);
    }

    /**
     * Show one contact-form message.
     */
    public function show(ContactMessage $contactMessage)
    {
        return $this->successResponse($contactMessage, 200);
    }

    /**
     * Set the review status of a contact-form message.
     */
    public function update(UpdateContactMessageRequest $request, ContactMessage $contactMessage)
    {
        $contactMessage->update($request->validated());

        return $this->successResponse($contactMessage, 200);
    }

    /**
     * Delete a contact-form message.
     */
    public function destroy(ContactMessage $contactMessage)
    {
        $contactMessage->delete();

        return $this->successResponse($contactMessage, 200);
    }
}
