<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\StoreServiceContactMessageRequest;
use App\Models\ServicePage;
use App\Models\ServicePageContactMessage;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Http\Request;

class ServicePageContactMessageController extends Controller
{
    use ApiResponse;

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    public function store(StoreServiceContactMessageRequest $request)
    {
        try {

            $data = $request->validated();
            $service = ServicePageContactMessage::create($data);

            $adminsIds = User::where('role', 'admin')->pluck('id')->toArray();
            $sender = User::where('id', '1')->where('role', 'admin')->first();
            $service = ServicePage::where('id', $data['service_page_id'])->select('slug')->first();

            $notificationData = [
                'user_ids' => $adminsIds,
                'sender_type' => 'user',
                'content' => 'لديك رسالة جديدة من صفحة الخدمة '.$service->slug,
            ];

            $this->notificationService->sendMultipleNotifications($notificationData, $sender);

            return $this->successResponse($service, 201);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), $e->getCode());
        }
    }

    public function update(ServicePageContactMessage $message, Request $request)
    {
        try {
            $request->validate([
                'status' => 'required|in:pending,processing,completed',
            ]);

            $status = $request->status;

            $message->update([
                'status' => $status,
            ]);

            return $this->successResponse($message, 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), $e->getCode());
        }
    }

    public function destroy(ServicePageContactMessage $message)
    {
        try {
            $message->delete();

            return $this->successResponse($message, 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), $e->getCode());
        }
    }
}
