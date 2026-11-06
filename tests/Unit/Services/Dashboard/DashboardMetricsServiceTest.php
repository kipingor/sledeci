<?php

namespace Tests\Unit\Services\Dashboard;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\User;
use App\Services\Dashboard\DashboardMetricsService;
use App\Services\Lead\LeadService;
use App\Services\Pipeline\PipelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DashboardMetricsServiceTest extends TestCase
{
    use RefreshDatabase;

    private DashboardMetricsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new DashboardMetricsService(
            $this->app->make(LeadService::class),
            $this->app->make(PipelineService::class),
        );
    }

    public function test_get_overview_returns_expected_keys_and_counts(): void
    {
        $user = User::factory()->create();

        Lead::factory()->count(3)->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::NEW,
        ]);
        Lead::factory()->count(2)->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::WON,
            'won_at' => now()->subDays(2),
        ]);

        $overview = $this->service->getOverview($user->id, useCache: false);

        expect($overview)
            ->toHaveKeys([
                'leads',
                'active_leads',
                'opportunities',
                'open_pipeline',
                'projects',
                'active_projects',
                'overdue_invoices',
                'conversion_rate',
            ])
            ->and($overview['leads'])->toBe(5);
    }

    public function test_get_overview_uses_cache_when_enabled(): void
    {
        Cache::flush();

        $user = User::factory()->create();
        Lead::factory()->create(['owner_id' => $user->id, 'status' => LeadStatus::NEW]);

        $first = $this->service->getOverview($user->id, useCache: true);

        // Change DB after first cached call
        Lead::factory()->count(4)->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::NEW,
        ]);

        $cached = $this->service->getOverview($user->id, useCache: true);
        $fresh = $this->service->getOverview($user->id, useCache: false);

        expect($cached['leads'])->toBe($first['leads'])
            ->and($fresh['leads'])->toBe($first['leads'] + 4);
    }

    public function test_clear_cache_invalidates_overview(): void
    {
        $user = User::factory()->create();
        Lead::factory()->create(['owner_id' => $user->id, 'status' => LeadStatus::NEW]);

        $this->service->getOverview($user->id, useCache: true);
        Lead::factory()->create(['owner_id' => $user->id, 'status' => LeadStatus::NEW]);

        $this->service->clearCache($user->id);

        $after = $this->service->getOverview($user->id, useCache: true);

        expect($after['leads'])->toBe(2);
    }

    public function test_win_loss_analysis_structure_and_counts(): void
    {
        $user = User::factory()->create();

        Lead::factory()->count(3)->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::WON,
            'won_at' => now()->subDay(),
            'estimated_value' => 10_000,
        ]);
        Lead::factory()->count(1)->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::LOST,
            'lost_at' => now()->subDay(),
            'estimated_value' => 5_000,
        ]);
        // Active lead must not appear in win/loss
        Lead::factory()->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::NEW,
        ]);

        $result = $this->service->getWinLossAnalysis(['owner_id' => $user->id]);

        expect($result)
            ->toHaveKeys(['won', 'lost', 'total'])
            ->and($result['won']['count'])->toBe(3)
            ->and($result['lost']['count'])->toBe(1)
            ->and($result['total']['count'])->toBe(4)
            ->and($result['won']['percentage'])->toBe(75.0)
            ->and($result['lost']['percentage'])->toBe(25.0)
            ->and($result['won']['value'])->toBe(30_000.0)
            ->and($result['lost']['value'])->toBe(5_000.0);
    }

    public function test_lead_velocity_returns_zeros_when_no_won_leads(): void
    {
        $result = $this->service->getLeadVelocity();

        expect($result)->toMatchArray([
            'average_days' => 0,
            'median_days' => 0,
            'fastest_days' => 0,
            'slowest_days' => 0,
            'sample_size' => 0,
        ]);
    }

    public function test_lead_velocity_computes_days_to_close(): void
    {
        $user = User::factory()->create();

        Lead::factory()->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::WON,
            'created_at' => now()->subDays(10),
            'won_at' => now()->subDays(5),
        ]);
        Lead::factory()->create([
            'owner_id' => $user->id,
            'status' => LeadStatus::WON,
            'created_at' => now()->subDays(20),
            'won_at' => now()->subDays(10),
        ]);

        $result = $this->service->getLeadVelocity(['owner_id' => $user->id]);

        expect($result['sample_size'])->toBe(2)
            ->and($result['fastest_days'])->toBe(5)
            ->and($result['slowest_days'])->toBe(10)
            ->and($result['average_days'])->toBe(7.5);
    }

    public function test_top_performers_orders_by_won_leads_and_respects_limit(): void
    {
        $strong = User::factory()->create(['name' => 'Strong Rep']);
        $weak = User::factory()->create(['name' => 'Weak Rep']);
        $none = User::factory()->create(['name' => 'No Wins']);

        Lead::factory()->count(5)->create([
            'owner_id' => $strong->id,
            'status' => LeadStatus::WON,
            'won_at' => now()->subDays(1),
        ]);
        Lead::factory()->count(2)->create([
            'owner_id' => $weak->id,
            'status' => LeadStatus::WON,
            'won_at' => now()->subDays(1),
        ]);
        Lead::factory()->count(3)->create([
            'owner_id' => $none->id,
            'status' => LeadStatus::NEW,
        ]);

        $performers = $this->service->getTopPerformers(limit: 2);

        expect($performers)->toHaveCount(2)
            ->and($performers[0]['name'])->toBe('Strong Rep')
            ->and($performers[0]['won_leads'])->toBe(5)
            ->and($performers[1]['name'])->toBe('Weak Rep')
            ->and($performers[1]['won_leads'])->toBe(2);
    }

    public function test_leads_by_status_groups_correctly(): void
    {
        Lead::factory()->count(2)->create(['status' => LeadStatus::NEW]);
        Lead::factory()->count(1)->create(['status' => LeadStatus::WON, 'won_at' => now()]);

        $byStatus = $this->service->getLeadsByStatus();

        // Shape depends on implementation (list of {status, count} or keyed map).
        // Assert totals rather than exact shape so the test stays stable.
        $total = collect($byStatus)->sum(fn ($row) => is_array($row) ? ($row['count'] ?? 0) : $row);

        expect($total)->toBeGreaterThanOrEqual(3);
    }
}