<?php

use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    BusinessProfile::current()->forceFill([
        'onboarding_completed_at' => now(),
    ])->save();

    CompanySetting::current();
});

test('super-admin and admin can view company settings', function (string $role) {
    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs($user)
        ->get(route('settings.company'))
        ->assertOk();
})->with(['super-admin', 'admin']);

test('super-admin can update company settings, upload logo, and test etims', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $user->assignRole('super-admin');

    $this->actingAs($user)
        ->patch(route('settings.company.update'), [
            'company_name' => 'Acme Ltd',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(CompanySetting::current()->fresh()->company_name)->toBe('Acme Ltd');

    $this->actingAs($user)
        ->post(route('settings.company.logo'), [
            'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $etimsResponse = $this->actingAs($user)
        ->getJson(route('settings.company.test-etims'));

    expect($etimsResponse->status())->not->toBe(403);
});

test('non-admin roles receive 403 on company settings routes', function (string $role) {
    Storage::fake('public');

    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs($user)->get(route('settings.company'))->assertForbidden();
    $this->actingAs($user)->patch(route('settings.company.update'), ['company_name' => 'Nope'])->assertForbidden();
    $this->actingAs($user)->post(route('settings.company.logo'), [
        'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
    ])->assertForbidden();
    $this->actingAs($user)->getJson(route('settings.company.test-etims'))->assertForbidden();
})->with(['sales', 'finance']);
