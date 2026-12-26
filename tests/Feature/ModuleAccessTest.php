<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceModuleAccess;
use App\Models\BusinessProfile;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Covers config/access.php + EnforceModuleAccess, and the user-management guards.
 */
class ModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['viewer', 'human resource', 'accountant', 'finance', 'auditor', 'project manager', 'field agent'] as $r) {
            Role::findOrCreate($r, 'web');
        }

        BusinessProfile::current()->forceFill([
            'onboarding_completed_at' => now(),
        ])->save();
    }

    private function userWith(?string $role): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_user_without_any_role_is_denied_everywhere_except_dashboard(): void
    {
        $user = $this->userWith(null);

        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/payroll')->assertForbidden();
        $this->actingAs($user)->get('/leads')->assertForbidden();
        $this->actingAs($user)->getJson('/api/v1/leads')->assertForbidden();
    }

    public function test_sales_cannot_open_payroll_or_hr(): void
    {
        $user = $this->userWith('sales');

        $this->actingAs($user)->get('/payroll')->assertForbidden();
        $this->actingAs($user)->get('/hr')->assertForbidden();
        $this->actingAs($user)->get('/invoices')->assertForbidden();
        $this->actingAs($user)->get('/leads')->assertOk();
    }

    public function test_accountant_can_reach_billing_but_not_crm(): void
    {
        $user = $this->userWith('accountant');

        $this->actingAs($user)->get('/invoices')->assertOk();
        $this->actingAs($user)->get('/leads')->assertForbidden();
    }

    public function test_human_resource_reaches_hr_and_payroll(): void
    {
        $user = $this->userWith('human resource');

        $this->actingAs($user)->get('/hr')->assertOk();
        $this->actingAs($user)->get('/payroll')->assertOk();
        $this->actingAs($user)->get('/users')->assertOk();
    }

    public function test_admin_has_access_to_everything(): void
    {
        foreach (['admin', 'super-admin'] as $role) {
            $admin = $this->userWith($role);

            $this->actingAs($admin)->get('/payroll')->assertOk();
            $this->actingAs($admin)->get('/hr')->assertOk();
            $this->actingAs($admin)->get('/leads')->assertOk();
        }
    }

    public function test_viewer_can_read_but_not_modify(): void
    {
        $viewer = $this->userWith('viewer');

        $this->actingAs($viewer)->get('/leads')->assertOk();
        $this->actingAs($viewer)->deleteJson('/leads/bulk-delete', ['ids' => [1]])->assertForbidden();
        $this->actingAs($viewer)->postJson('/api/v1/leads', ['name' => 'x'])->assertForbidden();
    }

    public function test_viewer_cannot_see_finance_or_people_modules(): void
    {
        $viewer = $this->userWith('viewer');

        $this->actingAs($viewer)->get('/payroll')->assertForbidden();
        $this->actingAs($viewer)->get('/invoices')->assertForbidden();
    }

    public function test_company_settings_are_admin_only(): void
    {
        $this->actingAs($this->userWith('sales'))->get('/settings/company')->assertForbidden();
        $this->actingAs($this->userWith('finance'))->get('/settings/company')->assertForbidden();
        $this->actingAs($this->userWith('admin'))->get('/settings/company')->assertOk();
        $this->actingAs($this->userWith('super-admin'))->get('/settings/company')->assertOk();
    }

    public function test_hr_cannot_grant_the_admin_role(): void
    {
        $hr = $this->userWith('human resource');

        foreach (['admin', 'super-admin'] as $role) {
            $email = "sneaky-{$role}@example.com";

            $this->actingAs($hr)->post('/users', [
                'name' => 'Sneaky',
                'email' => $email,
                'roles' => [$role],
            ])->assertForbidden();

            $this->assertDatabaseMissing('users', ['email' => $email]);
        }
    }

    public function test_hr_can_create_a_non_admin_user_with_a_real_role_name(): void
    {
        $hr = $this->userWith('human resource');

        $this->actingAs($hr)->post('/users', [
            'name' => 'New Hire',
            'email' => 'hire@example.com',
            'roles' => ['project manager'], // previously the UI sent 'pm', which threw RoleDoesNotExist
        ])->assertRedirect();

        $this->assertTrue(User::where('email', 'hire@example.com')->first()->hasRole('project manager'));
    }

    public function test_the_last_admin_cannot_be_deleted(): void
    {
        $admin = $this->userWith('admin');
        $other = $this->userWith('admin');

        // Deleting one of two admins is fine…
        $this->actingAs($admin)->delete("/users/{$other->id}")->assertRedirect();

        // …but the sole remaining admin is protected (and self-delete is blocked too).
        $this->assertSame(1, User::role('admin')->count());
        $this->actingAs($admin)->delete("/users/{$admin->id}");
        $this->assertSame(1, User::role('admin')->count());
    }

    public function test_two_factor_secrets_are_not_serialized(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => 'secret', 'two_factor_recovery_codes' => 'codes']);

        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->toArray());
    }

    public function test_every_role_referenced_in_the_access_map_is_seeded(): void
    {
        $this->seed(RoleSeeder::class);
        $known = Role::pluck('name')->all();

        $referenced = collect(config('access.modules'))->flatten()->merge(config('access.read_only_roles'))->unique()->filter();

        $this->assertSame([], $referenced->diff($known)->values()->all(), 'config/access.php references roles that RoleSeeder does not create');
    }

    public function test_self_registration_is_closed_when_disabled(): void
    {
        // Once an initial user exists, registration follows fortify.registration_enabled.
        $this->userWith('super-admin');
        config(['fortify.registration_enabled' => false]);

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Stranger', 'email' => 'stranger@example.com',
            'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'stranger@example.com']);
    }

    public function test_sign_up_closes_after_the_first_user_by_default(): void
    {
        $this->get('/register')->assertOk();
        $this->get('/login')->assertInertia(fn ($page) => $page->where('canRegister', true));

        User::factory()->create();

        $this->get('/register')->assertNotFound();
        $this->get('/login')->assertInertia(fn ($page) => $page->where('canRegister', false));
    }

    public function test_self_registered_users_get_no_role_and_no_module_access(): void
    {
        // The first user gets super-admin; subsequent self-registrations get no role.
        $this->userWith('super-admin');
        config(['fortify.registration_enabled' => true]);

        $this->post('/register', [
            'name' => 'Newcomer', 'email' => 'newcomer@example.com',
            'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!',
        ]);

        $user = User::where('email', 'newcomer@example.com')->firstOrFail();
        $this->assertCount(0, $user->getRoleNames());

        $user->markEmailAsVerified();
        $this->actingAs($user)->get('/payroll')->assertForbidden();
        $this->actingAs($user)->get('/invoices')->assertForbidden();
    }

    public function test_last_admin_cannot_be_demoted_via_role_update(): void
    {
        $superAdmin = $this->userWith('super-admin');

        // Keeping the super-admin role while updating profile details is allowed.
        $this->actingAs($superAdmin)->put("/users/{$superAdmin->id}", [
            'name' => 'Owner Updated',
            'email' => $superAdmin->email,
            'roles' => ['super-admin'],
        ])->assertRedirect();

        // Demoting the sole remaining administrator is rejected.
        $this->actingAs($superAdmin)->put("/users/{$superAdmin->id}", [
            'name' => 'Owner Updated',
            'email' => $superAdmin->email,
            'roles' => ['sales'],
        ])->assertStatus(422);

        $this->assertTrue($superAdmin->fresh()->hasRole('super-admin'));
    }

    public function test_super_admin_and_admin_can_view_any_project(): void
    {
        $owner = $this->userWith('project manager');
        $project = Project::factory()->create(['owner_id' => $owner->id]);

        $this->assertTrue($this->userWith('super-admin')->can('view', $project));
        $this->assertTrue($this->userWith('admin')->can('view', $project));
        $this->assertFalse($this->userWith('sales')->can('view', $project));
    }

    public function test_super_admin_and_admin_can_clear_dashboard_cache_via_api(): void
    {
        $this->actingAs($this->userWith('super-admin'))
            ->postJson('/api/v1/dashboard/clear-cache')
            ->assertOk();

        $this->actingAs($this->userWith('admin'))
            ->postJson('/api/v1/dashboard/clear-cache')
            ->assertOk();

        $this->actingAs($this->userWith('sales'))
            ->postJson('/api/v1/dashboard/clear-cache')
            ->assertForbidden();
    }

    public function test_super_admin_has_all_seeded_permissions(): void
    {
        $superAdmin = $this->userWith('super-admin');

        $this->assertTrue($superAdmin->can('manage settings'));
        $this->assertTrue($superAdmin->can('manage users'));
    }

    public function test_navigation_access_matches_what_each_role_can_open(): void
    {
        $sales = EnforceModuleAccess::navigationAccess($this->userWith('sales'));
        $this->assertTrue($sales['leads']);
        $this->assertTrue($sales['dashboard']);
        $this->assertTrue($sales['*']);
        $this->assertFalse($sales['payroll']);
        $this->assertFalse($sales['invoices']);
        $this->assertFalse($sales['@admin']);

        $none = EnforceModuleAccess::navigationAccess($this->userWith(null));
        $this->assertTrue($none['dashboard']);
        $this->assertFalse($none['leads']);
        $this->assertFalse($none['activities']);
        $this->assertFalse($none['*']);

        $admin = EnforceModuleAccess::navigationAccess($this->userWith('admin'));
        $this->assertNotContains(false, $admin);
    }

    public function test_navigation_access_is_shared_with_pages(): void
    {
        $this->actingAs($this->userWith('sales'))
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->where('auth.access.leads', true)
                ->where('auth.access.payroll', false));
    }
}
