<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\CashRunwayService;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\Dashboard\DashboardMetricsService;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Log;

class DashboardController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected DashboardMetricsService $metricsService,
        protected DailyBriefingService $briefing,
        protected CashRunwayService $runway,
    ) {
    }

    /**
     * Display the dashboard.
     */
    public function index(Request $request)
    {
        // Every signed-in user gets this page, so only send what it shows: figures load from role-checked APIs.
        return Inertia::render('dashboard/index', [
            // Weather, news and mail call outside APIs: load them after the page paints.
            'briefing' => Inertia::defer(fn () => $this->briefing->forUser($request->user())),
            ...$this->runwayProps($request->user()),
        ]);
    }

    /** Own defer group, so the money timeline never waits for weather and news. */
    private function runwayProps(User $user): array
    {
        $visible = CashRunwayService::visibleTo($user);

        return ['showRunway' => $visible]
            + ($visible ? ['runway' => Inertia::defer(fn () => $this->runway->forUser($user), 'runway')] : []);
    }

    /**
     * Get dashboard metrics via API.
     */
    public function metrics()
    {
        try {
            $metrics = $this->metricsService->getOverview();

            return response()->json([
                'success' => true,
                'data' => $metrics,
            ]);
        } catch (\Throwable $e) {
            Log::error('Dashboard metrics API error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load metrics',
            ], 500);
        }
    }

    /**
     * Clear dashboard cache.
     */
    public function clearCache()
    {
        try {
            $this->metricsService->clearCache();

            return response()->json([
                'success' => true,
                'message' => 'Dashboard cache cleared successfully',
            ]);
        } catch (\Throwable $e) {
            Log::error('Dashboard cache clear error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to clear cache',
            ], 500);
        }
    }
}
