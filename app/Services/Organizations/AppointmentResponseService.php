<?php

namespace App\Services\Organizations;

use App\Mail\AppointmentResponseMail;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class AppointmentResponseService
{
    use ApiResponse;

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Respond to a user appointment request by the organization.
     *
     * @param  array  $data  ['status' => 'accepted'|'rejected', 'organization_notes' => optional string]
     * @return array
     */
    public function respondToAppointment(Appointment $appointment, array $data, Organization $organization)
    {
        try {
            // 1. Validate input
            $validator = Validator::make($data, [
                'status' => 'required|in:confirmed,rejected',
                'organization_notes' => 'nullable|string|max:500',
            ]);

            if ($validator->fails()) {
                return [
                    'success' => false,
                    'code' => 422,
                    'errors' => $validator->errors(),
                ];
            }

            $validated = $validator->validated();

            // 2. Ensure appointment belongs to this organization
            if ($appointment->organization_id !== $organization->id) {
                return [
                    'success' => false,
                    'code' => 403,
                    'errors' => [
                        'ar' => 'هذا الموعد لا يخص هذا المركز.',
                        'en' => 'This appointment does not belong to this organization.',
                    ],
                ];
            }

            return DB::transaction(function () use ($appointment, $validated, $organization) {
                // Locked, so an answer and a cancellation sent at once cannot both go through.
                $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();

                if ($appointment->status !== 'pending') {
                    return [
                        'success' => false,
                        'code' => 409,
                        'errors' => [
                            'ar' => 'تم الرد على هذا الموعد مسبقًا.',
                            'en' => 'This appointment has already been responded to.',
                        ],
                    ];
                }

                // 4.1 Update appointment status
                $appointment->update([
                    'status' => $validated['status'],
                    'organization_notes' => $validated['organization_notes'] ?? null,
                    $validated['status'] === 'confirmed' ? 'confirmed_at' : 'rejected_at' => now(),
                ]);

                // 4.2 Send internal notification to user
                $user = User::find($appointment->user_id);

                if (! $user) {
                    Log::error("User not found for appointment ID: {$appointment->id}");
                }

                $notificationData = [
                    'sender_type' => 'organization',
                    'sender_id' => $organization->id,
                    'recipient_type' => 'user',
                    'recipient_id' => $user->id,
                    'content' => $validated['status'] === 'confirmed'
                        ? ($organization->accaptable_message ?? 'تم قبول الحجز الخاص بك.')
                        : ($organization->unaccaptable_message ?? 'تم رفض الحجز الخاص بك.'),
                ];

                $this->notificationService->sendNotification($notificationData, $organization);

                // 4.3 Send email to user
                if ($user && $user->email) {
                    try {
                        Mail::to($user->email, $user->name)
                            ->send(new AppointmentResponseMail($organization, $appointment, $validated['status']));
                    } catch (Exception $e) {
                        Log::error('Email sending failed (Appointment Response): '.$e->getMessage());
                        Log::error($e->getTraceAsString());
                    }
                } else {
                    Log::warning("Skipping email: User or User Email missing for appointment ID: {$appointment->id}");
                }

                return [
                    'success' => true,
                    'appointment' => $appointment,
                ];
            });
        } catch (Exception $e) {
            Log::error('Appointment response failed: '.$e->getMessage());

            return [
                'success' => false,
                'code' => 500,
                'errors' => [
                    'ar' => 'حدث خطأ أثناء الرد على الطلب.',
                    'en' => 'An error occurred while responding to the appointment.',
                ],
            ];
        }
    }
}
