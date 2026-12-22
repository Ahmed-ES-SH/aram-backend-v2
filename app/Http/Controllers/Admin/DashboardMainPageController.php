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
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DashboardMainPageController extends Controller
{
    use ApiResponse;

    /** Dashboard numbers may lag this long; nothing flushes them. */
    private const CACHE_SECONDS = 300;

    private const CHART_COLORS = ['#FF5733', '#33C1FF', '#8D33FF', '#33FF8A', '#FF33A8', '#FFC133'];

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
     * Admin only. Cached for 5 minutes.
     */
    public function getChartsData()
    {
        return $this->successResponse(Cache::remember('admin:charts', self::CACHE_SECONDS, fn () => $this->charts()), 200);
    }

    /**
     * @return array<string, int>
     */
    private function stats(): array
    {
        $usersCount = User::count();
        $organizationsCount = Organization::count();
        $promotersCount = Promoter::count();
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
     * @return array{users: list<array{month: string, users: int}>, services: mixed, organizations: list<array>}
     */
    private function charts(): array
    {
        // Arabic months in correct order
        $months = [
            'يناير',
            'فبراير',
            'مارس',
            'أبريل',
            'مايو',
            'يونيو',
            'يوليو',
            'أغسطس',
            'سبتمبر',
            'أكتوبر',
            'نوفمبر',
            'ديسمبر',
        ];

        // One grouped query for this year's sign-ups per month.
        $signUps = User::whereYear('created_at', Carbon::now()->year)
            ->selectRaw('MONTH(created_at) as month, COUNT(*) as total')
            ->groupBy('month')
            ->pluck('total', 'month');

        $usersData = [];
        foreach ($months as $index => $monthName) {
            $usersData[] = [
                'month' => $monthName,
                'users' => (int) ($signUps[$index + 1] ?? 0),
            ];
        }

        // Fetch services with their orders_count
        $services = ServicePage::select('slug', 'orders_count')
            ->orderBy('orders_count', 'desc') // optional: sort by usage
            ->get();

        // Map to required format
        $servicesData = $services->map(function ($item) {
            return [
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
     * Organizations per city, in the chart's city order, leaving out cities with none.
     *
     * @return list<array{name: string, value: int, color: string}>
     */
    private function getCentersDistribution(): array
    {
        $counts = Organization::whereNotNull('city')->groupBy('city')->selectRaw('city, COUNT(*) as total')->pluck('total', 'city');

        $chart = [];
        foreach (OmanCities::names() as $city) {
            if (! empty($counts[$city])) {
                $chart[] = [
                    'name' => $city,
                    'value' => (int) $counts[$city],
                    'color' => self::CHART_COLORS[count($chart) % count(self::CHART_COLORS)],
                ];
            }
        }

        return $chart;
    }
}
