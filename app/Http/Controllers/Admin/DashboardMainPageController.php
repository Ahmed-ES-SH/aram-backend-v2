<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\ServicePage;
use App\Models\User;
use App\Support\Http\ApiResponse;
use App\Support\Locations\OmanCities;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DashboardMainPageController extends Controller
{
    use ApiResponse;

    /** Dashboard numbers may lag this long; nothing flushes them. */
    private const CACHE_SECONDS = 300;

    /** One colour for each city, in the order of OmanCities::names(), so a city always keeps its own. */
    private const CITY_COLORS = [
        '#FF5733', '#33C1FF', '#8D33FF', '#33FF8A', '#FF33A8', '#FFC133',
        '#1F77B4', '#2CA02C', '#D62728', '#9467BD', '#8C564B', '#17BECF',
        '#BCBD22', '#E377C2', '#005F73', '#CA6702', '#3A0CA3', '#6A994E',
    ];

    private const UNKNOWN_CITY_COLOR = '#9CA3AF';

    /**
     * Count users, organizations, promoters, services, offers and coupons.
     *
     * Admin only. Cached for 5 minutes.
     */
    public function getStats()
    {
        return $this->successResponse(Cache::remember('admin:stats', self::CACHE_SECONDS, fn () => $this->stats()), 200);
    }

    /**
     * Show the dashboard charts: this year's sign-ups per month, orders per service and organizations per city.
     *
     * Admin only. Cached for 5 minutes. Months are counted in Oman time, and month and city names
     * follow `Accept-Language`.
     */
    public function getChartsData()
    {
        // The chart holds month and city names, so each language has its own copy.
        $key = 'admin:charts:'.app()->getLocale();

        return $this->successResponse(Cache::remember($key, self::CACHE_SECONDS, fn () => $this->charts()), 200);
    }

    /**
     * @return array<string, int>
     */
    private function stats(): array
    {
        $usersCount = User::count();
        $organizationsCount = Organization::count();
        $promotersCount = Promoter::withExistingAccount()->count();
        $servicesCount = ServicePage::count();
        $offersCount = Offer::count();
        $couponsCount = Coupon::count();

        return [
            'usersCount' => $usersCount,
            'organizationsCount' => $organizationsCount,
            'promotersCount' => $promotersCount,
            'servicesCount' => $servicesCount,
            'offersCount' => $offersCount,
            'couponsCount' => $couponsCount,
        ];
    }

    /**
     * @return array{users: list<array{month: string, users: int}>, services: list<array{id: int, slug: string, service: string, usage: int}>, organizations: list<array{name: string, value: int, color: string}>}
     */
    private function charts(): array
    {
        $signUps = $this->signUpsByMonth();

        $usersData = [];
        foreach (trans('dashboard.months') as $month => $monthName) {
            $usersData[] = [
                'month' => $monthName,
                'users' => (int) ($signUps[$month] ?? 0),
            ];
        }

        // Fetch services with their orders_count
        $services = ServicePage::select('id', 'slug', 'orders_count')
            ->orderBy('orders_count', 'desc') // optional: sort by usage
            ->get();

        // Map to required format
        $servicesData = $services->map(function ($item) {
            return [
                'id' => $item->id,
                'slug' => $item->slug,
                // Shortened for the axis, so two services can share it: tell them apart by id.
                'service' => Str::limit($item->slug, 10),
                'usage' => $item->orders_count,
            ];
        });

        return [
            'users' => $usersData,
            'services' => $servicesData->all(),
            'organizations' => $this->getCentersDistribution(),
        ];
    }

    /**
     * This year's sign-ups per month, with the year and its months in Oman time.
     *
     * @return Collection<int, int> month number => sign-ups
     */
    private function signUpsByMonth(): Collection
    {
        $omanNow = now(config('app.booking_timezone'));

        return User::whereBetween('created_at', [$omanNow->copy()->startOfYear()->utc(), $omanNow->copy()->endOfYear()->utc()])
            ->selectRaw("MONTH(CONVERT_TZ(created_at, '+00:00', ?)) as month, COUNT(*) as total", [$omanNow->format('P')])
            ->groupBy('month')
            ->pluck('total', 'month');
    }

    /**
     * Organizations per city, in the chart's city order, leaving out cities with none. The ones
     * with no known city come last, so the values add up to the number of organizations.
     *
     * @return list<array{name: string, value: int, color: string}>
     */
    private function getCentersDistribution(): array
    {
        $counts = Organization::groupBy('city')->selectRaw('city, COUNT(*) as total')->pluck('total', 'city');
        $unknown = (int) $counts->sum();

        $chart = [];
        foreach (OmanCities::names() as $position => $city) {
            if (! empty($counts[$city])) {
                $unknown -= (int) $counts[$city];
                $chart[] = [
                    'name' => OmanCities::label($city),
                    'value' => (int) $counts[$city],
                    'color' => self::CITY_COLORS[$position],
                ];
            }
        }

        if ($unknown > 0) {
            $chart[] = ['name' => trans('dashboard.unknown_city'), 'value' => $unknown, 'color' => self::UNKNOWN_CITY_COLOR];
        }

        return $chart;
    }
}
