<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\StoreServiceContactMessageRequest;
use App\Models\ServicePageContactMessage;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class ServicePageContactMessageController extends Controller
{
    use ApiResponse;

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Send a message from a service page's contact form.
     *
     * Admins get a notification. Answers with the saved message.
     *
     * @unauthenticated
     */
    public function store(StoreServiceContactMessageRequest $request)
    {
        $message = ServicePageContactMessage::create($request->validated())->refresh();

        $this->notificationService->sendMultipleNotifications([
            'user_ids' => User::admins()->pluck('id')->toArray(),
            'sender_type' => 'user',
            'content' => 'لديك رسالة جديدة من صفحة الخدمة '.$message->servicePage()->value('slug'),
        ], User::admins()->where('id', 1)->first());

        return $this->successResponse($message, 201);
    }

    /**
     * Change a service contact message's status.
     *
     * Admin only. Status is pending, processing or completed.
     */
    public function update(ServicePageContactMessage $message, Request $request)
    {
        $request->validate([
            'status' => 'required|in:pending,processing,completed',
        ]);

        $message->update(['status' => $request->status]);

        return $this->successResponse($message, 200);
    }

    /**
     * Delete a service contact message.
     *
     * Admin only.
     */
    public function destroy(ServicePageContactMessage $message)
    {
        $message->delete();

        return $this->successResponse($message, 200);
    }
}
