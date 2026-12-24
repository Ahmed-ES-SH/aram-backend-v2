<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Organization;
use App\Services\Organizations\AppointmentResponseService;
use App\Services\Organizations\AppointmentService;
use App\Services\Organizations\CancelAppointmentService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    use ApiResponse;

    /**
     * List the free time slots of an organization on one day.
     *
     * date is Y-m-d, today by default; interval is the slot length in minutes, 30 by default.
     *
     * @unauthenticated
     */
    public function availableTimes(Request $request, Organization $organization)
    {
        $this->validateSlotQuery($request);

        try {
            $date = $request->input('date', now()->toDateString());
            $interval = (int) $request->input('interval', 30); // minutes

            $openAt = $organization->open_at;
            $closeAt = $organization->close_at;

            if (! $openAt || ! $closeAt) {
                return $this->errorResponse([
                    'ar' => 'لم يتم تحديد ساعات العمل لهذا المركز.',
                    'en' => 'Working hours are not set for this organization.',
                ], 400);
            }

            $start = Carbon::parse("$date $openAt");
            $end = Carbon::parse("$date $closeAt");

            // Fetch booked times
            $dayStart = Carbon::parse($date)->startOfDay();
            $bookedAppointments = Appointment::where('organization_id', $organization->id)
                ->holdingTheirTime()
                ->whereBetween('start_time', [$dayStart, $dayStart->copy()->endOfDay()])
                ->get(['start_time', 'end_time']);

            $available = [];
            $current = $start->copy();

            while ($current < $end) {
                $slotStart = $current->copy();
                $slotEnd = $current->copy()->addMinutes($interval);

                // check if the slot overlaps with any existing appointment
                $isBooked = $bookedAppointments->contains(function ($appointment) use ($slotStart, $slotEnd) {
                    return ! ($slotEnd <= $appointment->start_time || $slotStart >= $appointment->end_time);
                });

                if (! $isBooked) {
                    $available[] = $slotStart->format('H:i');
                }

                $current->addMinutes($interval);
            }

            $data = [
                'date' => $date,
                'available_times' => $available,
            ];

            return $this->successResponse($data, 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List every time slot of an organization on one day, each marked booked or available.
     *
     * date is Y-m-d, today by default; interval is the slot length in minutes, 30 by default.
     *
     * @unauthenticated
     */
    public function allTimes(Request $request, Organization $organization)
    {
        $this->validateSlotQuery($request);

        try {
            $date = $request->input('date', now()->toDateString());
            $interval = (int) $request->input('interval', 30);

            $openAt = $organization->open_at;
            $closeAt = $organization->close_at;

            if (! $openAt || ! $closeAt) {
                return $this->errorResponse([
                    'ar' => 'لم يتم تحديد ساعات العمل لهذا المركز.',
                    'en' => 'Working hours are not set for this organization.',
                ], 400);
            }

            $start = Carbon::parse("$date $openAt");
            $end = Carbon::parse("$date $closeAt");

            // جلب المواعيد التي قد تتداخل مع نافذة العمل
            // Same rule as the booking check: cancelled and rejected bookings free their slot.
            $bookedAppointments = Appointment::where('organization_id', $organization->id)
                ->holdingTheirTime()
                ->where('start_time', '<', $end) // يبدأ قبل نهاية العمل
                ->where(function ($q) use ($start) {
                    // وينتهي بعد بداية العمل أو ليس له end_time
                    $q->where('end_time', '>', $start)
                        ->orWhereNull('end_time');
                })
                ->get(['id', 'start_time', 'end_time', 'user_id']);

            // حوّل إلى Carbons واعتبر end_time = start + 1 hour إذا كانت null
            $booked = $bookedAppointments->map(function ($a) use ($end) {
                $s = Carbon::parse($a->start_time);
                // إذا لم يوجد end_time نفترض ساعة واحدة فقط
                $e = $a->end_time
                    ? Carbon::parse($a->end_time)
                    : $s->copy()->addHour();

                // لا نجعل الانتهاء يتجاوز وقت إغلاق المركز (clamp)
                if ($e->greaterThan($end)) {
                    $e = $end->copy();
                }

                return [
                    'id' => $a->id,
                    'start' => $s,
                    'end' => $e,
                ];
            });

            $all = [];
            $current = $start->copy();

            while ($current < $end) {
                $slotStart = $current->copy();
                $slotEnd = $current->copy()->addMinutes($interval);

                if ($slotStart >= $end) {
                    break;
                }

                if ($slotEnd > $end) {
                    $slotEnd = $end->copy();
                }

                // التداخل: NOT (slotEnd <= appt.start OR slotStart >= appt.end)
                $isBooked = $booked->first(function ($appt) use ($slotStart, $slotEnd) {
                    return ! ($slotEnd <= $appt['start'] || $slotStart >= $appt['end']);
                }) !== null;

                $all[] = [
                    'time' => $slotStart->format('H:i'),
                    'status' => $isBooked ? 'booked' : 'available',
                ];

                $current->addMinutes($interval);
            }

            return $this->successResponse([
                'date' => $date,
                'all_times' => $all,
            ], 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List an organization's booked times, grouped by day.
     *
     * Each time has its status. Answers 404 with no body when there are none.
     *
     * @unauthenticated
     */
    public function calendar(Organization $organization)
    {
        try {
            $organizationId = $organization->id;

            // جلب جميع المواعيد الخاصة بالمركز المحدد
            $appointments = Appointment::where('organization_id', $organizationId)
                ->orderBy('start_time', 'asc')
                ->get();

            if ($appointments->isEmpty()) {
                return $this->noContentResponse();
            }

            // تحويل البيانات إلى شكل منسّق (grouped by day)
            $grouped = $appointments->groupBy(function ($appointment) {
                return Carbon::parse($appointment->start_time)->format('Y-m-d');
            })->map(function ($items, $day) {
                return [
                    'book_day' => $day,
                    'times' => $items->map(function ($item) {
                        return [
                            'time' => Carbon::parse($item->start_time)->format('H:i'),
                            'status' => $item->status ?? 'pending',
                        ];
                    })->values(),
                ];
            })->values();

            return $this->successResponse([
                'data' => $grouped,
                'count' => $appointments->count(),
            ], 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List an account's appointments, newest first, 10 a page.
     *
     * Only the account itself or an admin may read them. Filters: status and date (Y-m-d).
     */
    public function index(Request $request, string $type, int $id)
    {
        // Before the try block, whose catch would turn a validation error into a 500.
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);

        try {
            // Validate type
            if (! in_array($type, ['user', 'organization'])) {
                return $this->errorResponse([
                    'ar' => 'النوع غير صالح، يجب أن يكون user أو organization.',
                    'en' => 'Invalid type, must be user or organization.',
                ], 400);
            }

            if (! AccountAccess::canManage($request->user(), $type, $id)) {
                return $this->forbidden();
            }

            // Base query
            $query = Appointment::query()
                ->with(['user:id,name,image,email', 'organization:id,title,logo,email'])
                ->when($type === 'user', fn ($q) => $q->where('user_id', $id))
                ->when($type === 'organization', fn ($q) => $q->where('organization_id', $id));

            // Optional filters
            if ($request->has('status')) {
                $query->where('status', $request->get('status'));
            }

            if ($request->filled('date')) {
                $dayStart = Carbon::parse($request->get('date'))->startOfDay();
                $query->whereBetween('start_time', [$dayStart, $dayStart->copy()->endOfDay()]);
            }

            // Sorting and pagination
            $appointments = $query
                ->orderByDesc('start_time')
                ->paginate(10);

            // Response
            return $this->paginationResponse($appointments, 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Book an appointment with an organization for the signed-in user.
     *
     * The booking is saved as unpaid; a paid booking goes through the payment checkout. Answers 409 when
     * the time overlaps a pending or confirmed booking or a time the organization blocked.
     */
    public function store(Request $request, Organization $organization, AppointmentService $appointmentService)
    {
        try {
            $user = $request->user();

            if (AccountAccess::type($user) !== 'user') {
                return $this->forbidden();
            }

            $data = array_merge($request->all(), ['user_id' => $user->id]);
            $result = $appointmentService->create($data, $organization);

            if (! $result['success']) {
                return $this->errorResponse($result['errors'], $result['code']);
            }

            return $this->successResponse([
                'ar' => 'تم إرسال طلب الحجز بنجاح.',
                'en' => 'Booking request sent successfully.',
                'appointment' => $result['appointment'],
            ], 201);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Block times in an organization's calendar, so users cannot book them.
     *
     * appointments is a list of {start_time, end_time}. Only the organization itself may do this.
     */
    public function blockTimes(Request $request, Organization $organization)
    {
        if (! AccountAccess::owns($request->user(), 'organization', $organization->id)) {
            return $this->forbidden();
        }

        try {
            // التحقق من وجود المواعيد في الطلب
            if (! $request->has('appointments')) {
                return $this->errorResponse('No appointments provided', 400);
            }

            // تحويل JSON إلى مصفوفة PHP
            $appointments = is_array($request->appointments)
                ? $request->appointments
                : json_decode($request->appointments, true);

            if (empty($appointments)) {
                return $this->errorResponse('Appointments list is empty', 400);
            }

            $insertData = [];
            $now = now();

            foreach ($appointments as $appointment) {
                // التحقق من الحقول الأساسية
                if (empty($appointment['start_time']) || empty($appointment['end_time'])) {
                    continue; // تجاهل أي موعد ناقص البيانات الأساسية
                }

                // التأكد من عدم وجود موعد بنفس start/end لنفس المركز
                $exists = Appointment::where('organization_id', $organization->id)
                    ->where('start_time', $appointment['start_time'])
                    ->where('end_time', $appointment['end_time'])
                    ->exists();

                if ($exists) {
                    continue; // تخطي هذا الموعد لأنه مكرر
                }

                $insertData[] = [
                    'user_id' => null,
                    'organization_id' => $organization->id,
                    'start_time' => $appointment['start_time'],
                    'end_time' => $appointment['end_time'],
                    'price' => null,
                    'is_paid' => 0,
                    'status' => 'cancelled_by_org',
                    'user_notes' => 'تم التعليق من قبل المركز نفسة .',
                    'organization_notes' => 'تم التعليق من قبل المركز نفسة .',
                    'confirmed_at' => null,
                    'rejected_at' => null,
                    'cancelled_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            // إذا لم يكن هناك مواعيد جديدة، أعد رسالة مناسبة
            if (empty($insertData)) {
                return $this->errorResponse('No new appointments to insert', 409);
            }

            // إدخال جميع المواعيد دفعة واحدة
            Appointment::insert($insertData);

            return $this->successResponse([
                'message' => 'Appointments added successfully',
                'inserted_count' => count($insertData),
            ], 200);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Confirm or reject a pending appointment as the organization.
     *
     * The user gets a notification and an email.
     */
    public function respond(Request $request, Organization $organization, Appointment $appointment, AppointmentResponseService $service)
    {
        if (! AccountAccess::owns($request->user(), 'organization', $organization->id)) {
            return $this->forbidden();
        }

        $result = $service->respondToAppointment($appointment, $request->all(), $organization);

        if (! $result['success']) {
            return $this->errorResponse($result['errors'], $result['code']);
        }

        return $this->successResponse($result['appointment'], 200);
    }

    /**
     * Cancel an appointment as the user or the organization in it.
     */
    public function cancel(Request $request, Appointment $appointment, CancelAppointmentService $appointmentService)
    {
        return $this->cancelById($request, $appointment->id, $appointmentService);
    }

    /**
     * Deprecated shape of cancel(): the appointment id comes in the body.
     */
    public function cancelLegacy(Request $request, CancelAppointmentService $appointmentService)
    {
        $validated = $request->validate([
            'appointment_id' => 'required|exists:appointments,id',
        ]);

        return $this->cancelById($request, (int) $validated['appointment_id'], $appointmentService);
    }

    /**
     * Delete a past appointment as the user or the organization in it.
     *
     * Pending and confirmed appointments must be cancelled first.
     */
    public function destroy(Request $request, Appointment $appointment)
    {
        return $this->deleteAppointment($request, $appointment);
    }

    /**
     * Deprecated shape of destroy(): the appointment id comes in the body.
     */
    public function destroyLegacy(Request $request)
    {
        $validated = $request->validate([
            'appointment_id' => 'required|exists:appointments,id',
        ]);

        return $this->deleteAppointment($request, Appointment::findOrFail($validated['appointment_id']));
    }

    private function cancelById(Request $request, int $appointmentId, CancelAppointmentService $appointmentService)
    {
        $account = $request->user();
        $result = $appointmentService->cancelAppointment([
            'appointment_id' => $appointmentId,
            'cancler_id' => $account->id,
            'cancler_type' => AccountAccess::type($account),
        ]);

        if ($result['success']) {
            return $this->successResponse($result['message'], 200);
        }

        return $this->errorResponse($result['message'], 403);
    }

    private function deleteAppointment(Request $request, Appointment $appointment)
    {
        try {
            if (! $this->isParty($request->user(), $appointment)) {
                return $this->forbidden();
            }

            // ✅ Optional: Prevent deletion of active (pending/confirmed) appointments
            if (in_array($appointment->status, ['pending', 'confirmed'])) {
                return $this->errorResponse([
                    'ar' => 'لا يمكن حذف المواعيد النشطة، قم بإلغائها أولاً.',
                    'en' => 'You cannot delete active appointments. Please cancel them first.',
                ], 400);
            }

            // ✅ Perform deletion
            $appointment->delete();

            return $this->successResponse([
                'ar' => 'تم حذف الموعد بنجاح.',
                'en' => 'The appointment was deleted successfully.',
                'appointment_id' => $appointment->id,
            ], 200);
        } catch (Exception $e) {

            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * A slot length of 0 would never end the loop that builds the day's slots, so it is bounded.
     */
    private function validateSlotQuery(Request $request): void
    {
        $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'interval' => 'nullable|integer|min:5|max:240',
        ]);
    }

    private function isParty(mixed $account, Appointment $appointment): bool
    {
        return AccountAccess::owns($account, 'user', (int) $appointment->user_id)
            || AccountAccess::owns($account, 'organization', $appointment->organization_id);
    }

    private function forbidden(): JsonResponse
    {
        return $this->errorResponse([
            'ar' => 'غير مصرح لك بتنفيذ هذا الإجراء.',
            'en' => 'You are not allowed to do this.',
        ], 403);
    }
}
