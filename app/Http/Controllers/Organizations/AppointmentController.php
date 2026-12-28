<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Organization;
use App\Services\Organizations\AppointmentResponseService;
use App\Services\Organizations\AppointmentService;
use App\Services\Organizations\AppointmentSlots;
use App\Services\Organizations\CancelAppointmentService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly AppointmentSlots $slots) {}

    /**
     * List the free time slots of an organization on one day.
     *
     * date is Y-m-d, today in Oman by default; interval is the slot length in minutes, 30 by default.
     * Times that have passed are left out.
     *
     * @unauthenticated
     */
    public function availableTimes(Request $request, Organization $organization)
    {
        $this->validateSlotQuery($request);

        if (! $organization->open_at || ! $organization->close_at) {
            return $this->workingHoursMissing();
        }

        $date = $this->slotDate($request);
        $free = $this->slots->forDay($organization, $date, $this->slotMinutes($request))->where('free', true);

        return $this->successResponse(['date' => $date, 'available_times' => $free->pluck('time')->values()], 200);
    }

    /**
     * List every time slot of an organization on one day, each marked booked or available.
     *
     * date is Y-m-d, today in Oman by default; interval is the slot length in minutes, 30 by default.
     * A time that has passed is marked booked, because it cannot be booked any more.
     *
     * @unauthenticated
     */
    public function allTimes(Request $request, Organization $organization)
    {
        $this->validateSlotQuery($request);

        if (! $organization->open_at || ! $organization->close_at) {
            return $this->workingHoursMissing();
        }

        $date = $this->slotDate($request);
        $slots = $this->slots->forDay($organization, $date, $this->slotMinutes($request))
            ->map(fn (array $slot) => ['time' => $slot['time'], 'status' => $slot['free'] ? 'available' : 'booked']);

        return $this->successResponse(['date' => $date, 'all_times' => $slots], 200);
    }

    /**
     * List an organization's upcoming booked and blocked times, grouped by day.
     *
     * status is pending or confirmed for a booking and cancelled_by_org for a time the organization
     * blocked. Answers 404 with no body when there are none.
     *
     * @unauthenticated
     */
    public function calendar(Organization $organization)
    {
        $appointments = Appointment::where('organization_id', $organization->id)
            ->holdingTheirTime()
            ->endingAfter(AppointmentService::nowInOman())
            ->orderBy('start_time')
            ->get(['start_time', 'status']);

        if ($appointments->isEmpty()) {
            return $this->noContentResponse();
        }

        $days = $appointments->groupBy(fn (Appointment $appointment) => $appointment->start_time->toDateString())
            ->map(fn ($times, string $day) => [
                'book_day' => $day,
                'times' => $times->map(fn (Appointment $appointment) => [
                    'time' => $appointment->start_time->format('H:i'),
                    'status' => $appointment->status,
                ])->values(),
            ])->values();

        return $this->successResponse(['data' => $days, 'count' => $appointments->count()], 200);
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
            if ($request->filled('status')) {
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
     * appointments is a list of {start_time, end_time}, the clock time in Oman. Times that have
     * already passed are skipped. Only the organization itself may do this.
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

            if (empty($appointments) || ! is_array($appointments)) {
                return $this->errorResponse('Appointments list is empty', 400);
            }

            $insertData = [];
            $now = now();

            foreach ($this->upcomingBlocks($appointments) as $block) {
                // التأكد من عدم وجود موعد بنفس start/end لنفس المركز
                if (Appointment::where('organization_id', $organization->id)->where($block)->exists()) {
                    continue; // تخطي هذا الموعد لأنه مكرر
                }

                $insertData[] = [
                    ...$block,
                    'user_id' => null,
                    'organization_id' => $organization->id,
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
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * The complete items that have not ended yet, in the form they are saved in. Incomplete items
     * and past ones are left out: a page that blocks a whole day may send hours already gone.
     *
     * @param  array<int|string, mixed>  $items
     * @return list<array{start_time: string, end_time: string}>
     *
     * @throws ValidationException when a complete item has a time that cannot be read, or ends before it starts
     */
    private function upcomingBlocks(array $items): array
    {
        $complete = array_filter($items, fn (mixed $item) => ! empty($item['start_time']) && ! empty($item['end_time']));
        // The clock time in Oman, without a zone.
        $format = 'date_format:Y-m-d H:i,Y-m-d H:i:s,Y-m-d\TH:i,Y-m-d\TH:i:s';

        Validator::make(['appointments' => $complete], [
            'appointments.*.start_time' => $format,
            'appointments.*.end_time' => [$format, 'after:appointments.*.start_time'],
        ])->validate();

        return collect($complete)
            ->map(fn (array $item) => [
                'start_time' => Carbon::parse($item['start_time'])->toDateTimeString(),
                'end_time' => Carbon::parse($item['end_time'])->toDateTimeString(),
            ])
            ->filter(fn (array $block) => $block['end_time'] > AppointmentService::nowInOman()->toDateTimeString())
            ->values()
            ->all();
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
     * Cancel a pending or confirmed appointment as the user or the organization in it.
     *
     * Answers 409 when it is already cancelled, rejected or done. To free a time the organization
     * blocked, delete it instead.
     */
    public function cancel(Request $request, Appointment $appointment, CancelAppointmentService $cancellation)
    {
        if (! $this->isParty($request->user(), $appointment)) {
            return $this->forbidden();
        }

        if (! $cancellation->cancel($appointment, $request->user())) {
            return $this->errorResponse([
                'ar' => 'لا يمكن إلغاء هذا الموعد لأنه لم يعد نشطا.',
                'en' => 'This appointment can no longer be cancelled.',
            ], 409);
        }

        return $this->successResponse('The appointment was cancelled successfully.', 200);
    }

    /**
     * Deprecated shape of cancel(): the appointment id comes in the body.
     */
    public function cancelLegacy(Request $request, CancelAppointmentService $cancellation)
    {
        $validated = $request->validate([
            'appointment_id' => 'required|exists:appointments,id',
        ]);

        return $this->cancel($request, Appointment::findOrFail($validated['appointment_id']), $cancellation);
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

    private function deleteAppointment(Request $request, Appointment $appointment)
    {
        try {
            if (! $this->isParty($request->user(), $appointment)) {
                return $this->forbidden();
            }

            // ✅ Optional: Prevent deletion of active (pending/confirmed) appointments
            if (in_array($appointment->status, Appointment::OPEN_STATUSES, true)) {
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

    private function slotDate(Request $request): string
    {
        return $request->input('date') ?? AppointmentService::nowInOman()->toDateString();
    }

    private function slotMinutes(Request $request): int
    {
        return (int) ($request->input('interval') ?? Appointment::DEFAULT_MINUTES);
    }

    private function workingHoursMissing(): JsonResponse
    {
        return $this->errorResponse([
            'ar' => 'لم يتم تحديد ساعات العمل لهذا المركز.',
            'en' => 'Working hours are not set for this organization.',
        ], 400);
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
