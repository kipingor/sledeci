<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulesSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        BusinessProfile::current()->forceFill(['onboarding_completed_at' => now()])->save();
    }

    private function userWith(string $role): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->assignRole($role));
    }

    public function test_all_modules_are_on_by_default(): void
    {
        $this->actingAs($this->userWith('admin'))
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('disabledModules', []));
    }

    public function test_admin_turns_modules_off_and_everyone_sees_it(): void
    {
        $this->actingAs($this->userWith('admin'))
            ->post('/onboarding/modules', ['enabled' => ['sales', 'finance']])
            ->assertRedirect();

        $disabled = CompanySetting::current()->disabled_modules;
        $this->assertContains('payroll', $disabled);
        $this->assertNotContains('sales', $disabled);

        $this->actingAs($this->userWith('sales'))
            ->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('disabledModules', $disabled));
    }

    public function test_select_none_turns_everything_off(): void
    {
        $this->actingAs($this->userWith('admin'))
            ->post('/onboarding/modules', ['enabled' => []])
            ->assertRedirect();

        $this->assertCount(10, CompanySetting::current()->disabled_modules);
    }

    public function test_only_admins_can_change_modules(): void
    {
        $this->actingAs($this->userWith('sales'))
            ->post('/onboarding/modules', ['enabled' => []])
            ->assertForbidden();
    }

    public function test_unknown_modules_are_rejected(): void
    {
        $this->actingAs($this->userWith('admin'))
            ->post('/onboarding/modules', ['enabled' => ['bitcoin']])
            ->assertSessionHasErrors('enabled.0');
    }
}
