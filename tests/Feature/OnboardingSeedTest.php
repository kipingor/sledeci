<?php

use App\Models\BusinessProfile;
use App\Models\PipelineStage;
use App\Models\ProjectTemplate;
use App\Models\User;

function onboardingAdmin(): User
{
    BusinessProfile::current()->forceFill(['onboarding_completed_at' => null])->save();

    return tap(User::factory()->create())->assignRole('super-admin');
}

function fillRequiredProfile(): void
{
    $profile = BusinessProfile::current();

    foreach (BusinessProfile::REQUIRED_FOR_ONBOARDING as $field) {
        $profile->{$field} = in_array($field, ['services', 'target_regions'], true) ? ['x'] : ($field === 'pricing_currency' ? 'KES' : 'x');
    }

    $profile->save();
}

test('opening onboarding installs the essential seed data', function () {
    $admin = onboardingAdmin();
    expect(PipelineStage::count())->toBe(0);

    $this->actingAs($admin)->get(route('onboarding.show'))->assertOk();
    $this->actingAs($admin)->get(route('onboarding.show'))->assertOk(); // re-run is harmless

    expect(PipelineStage::count())->toBeGreaterThan(0)
        ->and(PipelineStage::count())->toBe(PipelineStage::distinct()->count('key'));
});

test('finishing onboarding installs templates only when asked', function (bool $install, int $expected) {
    $admin = onboardingAdmin();
    fillRequiredProfile();

    $this->actingAs($admin)
        ->post(route('onboarding.complete'), ['install_templates' => $install])
        ->assertRedirect(route('web.dashboard'));

    expect(ProjectTemplate::count())->toBe($expected);
})->with([
    'opted in' => [true, 2],
    'opted out' => [false, 0],
]);
