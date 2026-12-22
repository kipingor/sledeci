<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\Lead;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Sidebar links that used to 500 or return raw JSON to an Inertia visit.
 */
class SidebarReportPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_lead_analytics_and_performance_render_real_figures(): void
    {
        Lead::factory()->count(3)->create(['owner_id' => $this->admin->id, 'status' => 'new']);
        Lead::factory()->create(['owner_id' => $this->admin->id, 'status' => 'won', 'won_at' => now()->addDays(2)]);

        $this->actingAs($this->admin)->get('/analytics/leads')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('analytics/leads')
                ->where('analytics.totalLeads', 4)
                ->where('analytics.leadsByStatus.Won', 1)
                ->where('analytics.conversionRate', 25));

        $this->actingAs($this->admin)->get('/analytics/performance')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('analytics/performance')
                ->where('metrics.conversionDays', 2)
                ->has('metrics.topPerformers', 1));
    }

    public function test_my_visits_sends_users_without_an_agent_profile_to_the_agents_list(): void
    {
        $this->actingAs($this->admin)->get('/my-visits')
            ->assertRedirect(route('web.field-agents.index'))
            ->assertSessionHas('error');
    }

    public function test_inventory_lookup_is_a_page_without_q_and_json_with_it(): void
    {
        Product::create(['name' => 'Valve', 'sku' => 'V-1', 'barcode' => '123', 'active' => true]);
        Product::create(['name' => 'Old valve', 'sku' => 'V-2', 'barcode' => '999', 'active' => false]);

        $this->actingAs($this->admin)->get('/inventory/lookup')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('inventory/lookup'));
        $this->actingAs($this->admin)->get('/inventory/lookup?q=123')->assertOk()->assertJsonPath('product.name', 'Valve');
        // An inactive product is not found by barcode (the OR used to escape the active filter).
        $this->actingAs($this->admin)->get('/inventory/lookup?q=999')->assertNotFound();
    }

    public function test_financing_report_explains_each_score_factor(): void
    {
        $this->actingAs($this->admin)->get('/financing/report')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('financing/report')
                ->has('report.score_breakdown', 4)
                ->where('report.summary.has_recent_billing', false));
    }

    public function test_etims_pages_explain_when_etims_is_off_without_calling_kra(): void
    {
        Http::fake();

        $this->actingAs($this->admin)->get('/etims/test-connection')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('etims/status')->where('error', fn ($e) => str_contains($e, 'switched off')));

        Http::assertNothingSent();
    }

    public function test_etims_codes_call_the_kra_oscu_sandbox_path(): void
    {
        CompanySetting::current()->forceFill(['etims_enabled' => true, 'etims_taxpayer_pin' => 'P000000000A'])->save();
        Cache::flush();
        Http::fake(['*' => Http::response(['resultCd' => '000', 'resultMsg' => 'OK', 'data' => ['clsList' => []]])]);

        $this->actingAs($this->admin)->get('/etims/standard-codes')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('etims/status')->where('error', null));

        Http::assertSent(fn ($request) => $request->url() === 'https://etims-api-sbx.kra.go.ke/etims-api/selectCodeList');
    }
}
