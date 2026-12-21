<?php

namespace App\Http\Controllers\Web;

use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lead analytics and team performance pages (sidebar: Leads → Lead analytics,
 * Deals → Performance). Every figure comes from the leads table; nothing is
 * estimated or hard-coded.
 */
class LeadAnalyticsController extends Controller
{
    public function getLeadAnalytics(Request $request): Response
    {
        [$period, $range] = $this->period($request);
        $user = $request->user();

        $total = $this->leads($user)->count();
        $inRange = $this->leads($user)->whereBetween('created_at', $range);
        $newCount = (clone $inRange)->count();
        $wonCount = (clone $inRange)->where('status', LeadStatus::WON->value)->count();

        return Inertia::render('analytics/leads', [
            'period' => $period,
            'analytics' => [
                'totalLeads' => $total,
                'newLeads' => $newCount,
                'conversionRate' => $newCount ? round($wonCount / $newCount * 100, 1) : 0,
                'averageLeadValue' => round((float) $this->leads($user)->whereNotNull('estimated_value')->avg('estimated_value'), 2),
                'leadsByStatus' => $this->countBy($user, 'status', fn ($v) => LeadStatus::tryFrom((string) $v)?->label() ?? (string) $v),
                // Leads have no "source" column: `type` (document / conversation) is where they came from.
                'leadsBySource' => $this->countBy($user, 'type', fn ($v) => $v ? ucfirst((string) $v) : 'Unknown'),
                'trendsData' => $this->trends($user),
            ],
        ]);
    }

    public function getPerformanceMetrics(Request $request): Response
    {
        [$period, $range] = $this->period($request);
        $user = $request->user();

        $inRange = $this->leads($user)->whereBetween('created_at', $range);
        $newCount = (clone $inRange)->count();
        $won = (clone $inRange)->where('status', LeadStatus::WON->value)->whereNotNull('won_at')->toBase()->get(['created_at', 'won_at']);
        $contacted = (clone $inRange)->whereNotNull('contacted_at')->toBase()->get(['created_at', 'contacted_at']);
        $wonCount = (clone $inRange)->where('status', LeadStatus::WON->value)->count();
        $conversionRate = $newCount ? $wonCount / $newCount * 100 : 0;
        $qualityScore = min(100, $conversionRate * 3);

        return Inertia::render('analytics/performance', [
            'period' => $period,
            'metrics' => [
                'responseHours' => $this->averageGap($contacted, 'contacted_at', 3600),
                'conversionDays' => $this->averageGap($won, 'won_at', 86400),
                'leadQuality' => ['score' => round($qualityScore, 1), 'grade' => $this->grade($qualityScore)],
                'topPerformers' => $user->isAdmin() ? $this->topPerformers($range) : [],
            ],
        ]);
    }

    private function leads(User $user): Builder
    {
        return Lead::query()->when(! $user->isAdmin(), fn ($q) => $q->where('owner_id', $user->id));
    }

    /** @return array{0: string, 1: array{0: Carbon, 1: Carbon}} */
    private function period(Request $request): array
    {
        $period = $request->validate(['period' => 'sometimes|in:week,month,quarter,year'])['period'] ?? 'month';
        $start = match ($period) {
            'week' => now()->subWeek(),
            'quarter' => now()->subQuarter(),
            'year' => now()->subYear(),
            default => now()->subMonth(),
        };

        return [$period, [$start, now()]];
    }

    /** Counts per raw column value, read without model casts (status is an enum cast). */
    private function countBy(User $user, string $column, callable $label): array
    {
        return $this->leads($user)->toBase()
            ->select($column, DB::raw('count(*) as total'))
            ->groupBy($column)
            ->get()
            ->mapWithKeys(fn ($row) => [$label($row->{$column}) => (int) $row->total])
            ->all();
    }

    private function trends(User $user): array
    {
        return collect(range(5, 0))->map(function (int $ago) use ($user) {
            $month = now()->subMonthsNoOverflow($ago);
            $q = $this->leads($user)->whereBetween('created_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()]);

            return [
                'month' => $month->format('M'),
                'leads' => (clone $q)->count(),
                'conversions' => (clone $q)->where('status', LeadStatus::WON->value)->count(),
            ];
        })->all();
    }

    /** Average time from created_at to $column, in units of $seconds; null when there is no data. */
    private function averageGap($rows, string $column, int $seconds): ?float
    {
        if ($rows->isEmpty()) {
            return null;
        }

        $avg = $rows->avg(fn ($r) => max(0, Carbon::parse($r->{$column})->getTimestamp() - Carbon::parse($r->created_at)->getTimestamp()));

        return round($avg / $seconds, 1);
    }

    private function topPerformers(array $range): array
    {
        return Lead::query()->toBase()
            ->leftJoin('users', 'users.id', '=', 'leads.owner_id')
            ->whereBetween('leads.created_at', $range)
            ->groupBy('leads.owner_id', 'users.name')
            ->select('users.name', DB::raw('count(*) as leads_count'), DB::raw("sum(case when leads.status = 'won' then 1 else 0 end) as won_count"))
            ->orderByDesc('leads_count')
            ->limit(5)
            ->get()
            ->map(fn ($r) => ['name' => $r->name ?? 'Unassigned', 'leads' => (int) $r->leads_count, 'won' => (int) $r->won_count])
            ->all();
    }

    private function grade(float $score): string
    {
        return match (true) {
            $score >= 90 => 'A+',
            $score >= 80 => 'A',
            $score >= 70 => 'B',
            $score >= 60 => 'C',
            $score >= 50 => 'D',
            default => 'F',
        };
    }
}
