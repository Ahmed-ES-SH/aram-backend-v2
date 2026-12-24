<?php

namespace App\Services\Organizations;

use App\Mail\AppointmentRequestedMail;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class AppointmentService
{
    /** A booking without an end time lasts this long. */
    public const DEFAULT_MINUTES = 30;

    private const OUTSIDE_HOURS = [
        'ar' => 'الوقت المحدد خارج ساعات العمل.',
        'en' => 'Selected time is outside working hours.',
    ];

    private const TAKEN = [
        'ar' => 'هذا الموعد محجوز بالفعل.',
        'en' => 'This time slot is already booked.',
    ];

    private const CLOSED = [
        'ar' => 'هذا المركز لا يستقبل الحجوزات حاليا.',
        'en' => 'This organization is not taking bookings.',
    ];

    private const PAST = [
        'ar' => 'لا يمكن الحجز في وقت مضى.',
        'en' => 'Selected time has already passed.',
    ];

    protected $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Create a new appointment and handle notifications & emails
     */
    public function create(array $data, Organization $organization)
    {
        try {
            // 1. Validate
            $validator = Validator::make($data, [
                'user_id' => 'required|exists:users,id',
                'start_time' => 'required|date_format:Y-m-d H:i',
                'end_time' => 'nullable|date_format:Y-m-d H:i:s|after:start_time',
                'user_notes' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return [
                    'success' => false,
                    'code' => 422,
                    'errors' => $validator->errors(),
                ];
            }

            $validated = $validator->validated();

            $start = Carbon::parse($validated['start_time']);
            $end = isset($validated['end_time'])
                ? Carbon::parse($validated['end_time'])
                : $start->copy()->addMinutes(self::DEFAULT_MINUTES);

            if ($refusal = $this->whyNotOffered($organization, $start)) {
                return ['success' => false, 'code' => 422, 'errors' => $refusal];
            }

            if (! $this->withinWorkingHours($organization, $start, $end)) {
                return ['success' => false, 'code' => 400, 'errors' => self::OUTSIDE_HOURS];
            }

            // ✅ 4. Begin Transaction
            return DB::transaction(function () use ($validated, $organization, $start, $end) {

                // 4.1 Lock the organization so two requests can't book the same slot at once.
                Organization::whereKey($organization->id)->lockForUpdate()->first();

                if ($this->slotIsTaken($organization->id, $start, $end)) {
                    return ['success' => false, 'code' => 409, 'errors' => self::TAKEN];
                }

                // 4.2 Create appointment
                $appointment = Appointment::create([
                    'user_id' => $validated['user_id'],
                    'organization_id' => $organization->id,
                    'start_time' => $start,
                    'end_time' => $end,
                    'price' => $organization->confirmation_price,
                    'status' => 'pending',
                    // A paid booking is made only by ProcessBookPaymentService, once Stripe confirms the payment.
                    'is_paid' => false,
                    'user_notes' => $validated['user_notes'] ?? null,
                ]);

                // 4.3 Send internal notification (inside transaction)
                $notificationData = [
                    'sender_type' => 'user',
                    'sender_id' => $validated['user_id'],
                    'recipient_type' => 'organization',
                    'recipient_id' => $organization->id,
                    'content' => "قام المستخدم بإرسال طلب حجز بتاريخ {$start->format('Y-m-d H:i')}",
                ];

                $this->notificationService->sendNotification($notificationData, User::find($validated['user_id']));

                // 4.4 Queue the email; the try keeps a failure to queue it from rolling back the booking.
                try {
                    Mail::to($organization->email, $organization->title)
                        ->send(new AppointmentRequestedMail($organization, $appointment));
                } catch (Exception $e) {
                    Log::error('Email sending failed: '.$e->getMessage());
                }

                return [
                    'success' => true,
                    'appointment' => $appointment,
                ];
            });
        } catch (Exception $e) {
            Log::error('Appointment creation failed: '.$e->getMessage());

            return [
                'success' => false,
                'code' => 500,
                'errors' => [
                    'ar' => 'حدث خطأ أثناء إنشاء الحجز.',
                    'en' => 'An error occurred while creating the appointment.',
                ],
            ];
        }
    }

    /**
     * Why a new booking request is refused whatever the calendar holds, as the bilingual error to
     * return, or null. It is not asked again when a payment arrives, because the buyer may have
     * paid just before the time started.
     *
     * @return array{ar: string, en: string}|null
     */
    public function whyNotOffered(Organization $organization, Carbon $start): ?array
    {
        if (! $organization->booking_status) {
            return self::CLOSED;
        }

        $startInOman = Carbon::parse($start->toDateTimeString(), config('app.booking_timezone'));

        return $startInOman->isPast() ? self::PAST : null;
    }

    /**
     * Why a time cannot be booked, as the bilingual error to return, or null when it can.
     * Free and paid bookings both call this; a caller about to save a booking checks again
     * after locking the organization's row.
     *
     * @return array{ar: string, en: string}|null
     */
    public function whyUnbookable(Organization $organization, Carbon $start, Carbon $end): ?array
    {
        if (! $this->withinWorkingHours($organization, $start, $end)) {
            return self::OUTSIDE_HOURS;
        }

        return $this->slotIsTaken($organization->id, $start, $end) ? self::TAKEN : null;
    }

    private function withinWorkingHours(Organization $organization, Carbon $start, Carbon $end): bool
    {
        $date = $start->toDateString();

        return $start >= Carbon::parse("$date {$organization->open_at}")
            && $end <= Carbon::parse("$date {$organization->close_at}");
    }

    /**
     * Whether a pending or confirmed appointment, or a time the organization blocked, overlaps the given time range.
     */
    private function slotIsTaken(int $organizationId, Carbon $start, Carbon $end): bool
    {
        return Appointment::where('organization_id', $organizationId)
            ->holdingTheirTime()
            ->where('start_time', '<', $end)
            ->where(function ($query) use ($start) {
                // Older rows may lack end_time; bookings default to 30 minutes.
                $query->where('end_time', '>', $start)
                    ->orWhere(function ($query) use ($start) {
                        $query->whereNull('end_time')
                            ->where('start_time', '>', $start->copy()->subMinutes(30));
                    });
            })
            ->exists();
    }
}
