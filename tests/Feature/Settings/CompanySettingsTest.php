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

test('an admin who has not finished onboarding can set branding from onboarding', function () {
    Storage::fake('public');
    BusinessProfile::current()->forceFill(['onboarding_completed_at' => null])->save();

    $user = User::factory()->create();
    $user->assignRole('admin');

    $this->actingAs($user)
        ->post(route('onboarding.theme.update'), ['mode' => 'logo'])
        ->assertSessionHasErrors('theme');

    $this->actingAs($user)
        ->post(route('onboarding.theme.update'), ['mode' => 'custom', 'brand_primary' => '#aa0000', 'brand_secondary' => 'red'])
        ->assertSessionHasErrors('brand_secondary');

    $this->actingAs($user)
        ->post(route('onboarding.theme.update'), ['mode' => 'custom', 'brand_primary' => '#aa0000', 'brand_secondary' => '#111111'])
        ->assertSessionHasNoErrors();

    expect(CompanySetting::current()->fresh())
        ->brand_primary->toBe('#AA0000')
        ->theme_from_logo->toBeFalse();

    $this->actingAs($user)
        ->post(route('onboarding.logo.upload'), ['logo' => UploadedFile::fake()->image('logo.png', 50, 50)])
        ->assertSessionHasNoErrors();

    $path = CompanySetting::current()->fresh()->company_logo_path;
    Storage::disk('public')->assertExists($path);

    $this->actingAs($user)->delete(route('onboarding.logo.destroy'))->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($path);
});

test('theme can be matched to a coloured logo', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $user->assignRole('admin');

    $image = imagecreatetruecolor(40, 40);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 200));
    ob_start();
    imagepng($image);
    $png = ob_get_clean();

    $this->actingAs($user)
        ->post(route('onboarding.logo.upload'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $png)])
        ->assertSessionHasNoErrors();

    $this->actingAs($user)
        ->post(route('onboarding.theme.update'), ['mode' => 'logo'])
        ->assertSessionHasNoErrors();

    // rgb(30,90,200) quantised to steps of 24
    expect(CompanySetting::current()->fresh()->brand_primary)->toBe('#1860C0');
})->skip(! extension_loaded('gd'), 'GD is not installed');

test('non-admins cannot change branding from onboarding', function () {
    $user = User::factory()->create();
    $user->assignRole('sales');

    $this->actingAs($user)->post(route('onboarding.theme.update'), ['mode' => 'logo'])->assertForbidden();
});
