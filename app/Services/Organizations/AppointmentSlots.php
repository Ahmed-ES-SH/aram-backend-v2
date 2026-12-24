<?php

namespace App\Services\Organizations;

use App\Models\Appointment;
use App\Models\Organization;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * An organization's working day cut into slots, with the same rules a booking request is held to.
 */
class AppointmentSlots
{
    /**
     * The slots of one day, from opening until the last one that ends by closing time.
     *
     * @return Collection<int, array{time: string, free: bool}>
     */
    public function forDay(Organization $organization, string $date, int $minutes): Collection
    {
        $closing = Carbon::parse("$date {$organization->close_at}");
        $held = $this->appointmentsHolding($organization, $date);
        $now = AppointmentService::nowInOman();
        $slots = collect();

        for ($start = Carbon::parse("$date {$organization->open_at}"); $start->copy()->addMinutes($minutes) <= $closing; $start = $start->copy()->addMinutes($minutes)) {
            $end = $start->copy()->addMinutes($minutes);
            $taken = $held->contains(fn (Appointment $appointment) => $start < $appointment->endsAt() && $end > $appointment->start_time);

            $slots->push(['time' => $start->format('H:i'), 'free' => ! $taken && $start >= $now]);
        }

        return $slots;
    }

    /**
     * @return Collection<int, Appointment>
     */
    private function appointmentsHolding(Organization $organization, string $date): Collection
    {
        $day = Carbon::parse($date);

        // A blocked time can start on an earlier day.
        return Appointment::where('organization_id', $organization->id)
            ->holdingTheirTime()
            ->where('start_time', '<=', $day->copy()->endOfDay())
            ->endingAfter($day->copy()->startOfDay())
            ->get(['start_time', 'end_time']);
    }
}
