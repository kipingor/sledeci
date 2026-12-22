<?php

use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    BusinessProfile::current()->forceFill(['onboarding_completed_at' => now()])->save();
    CompanySetting::current();
});

function homepageAdmin(string $role = 'admin'): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('the homepage uses the default template until one is chosen', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('welcome')->where('template', 'default'));
});

test('admins can choose a homepage template and visitors see it', function (string $role) {
    $this->actingAs(homepageAdmin($role))
        ->patch(route('settings.company.homepage'), [
            'homepage_template' => 'spotlight',
            'homepage_match_theme' => false,
            'homepage_headline' => 'Solar for every home',
            'homepage_intro' => 'We install and maintain solar systems across Kenya.',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $settings = CompanySetting::current();
    expect($settings->homepage_template)->toBe('spotlight')
        ->and($settings->homepage_match_theme)->toBeFalse()
        ->and($settings->brandPalette()['on_website'])->toBeFalse();

    auth()->logout();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('template', 'spotlight')
            ->where('company.headline', 'Solar for every home')
            ->where('brand.on_website', false));
})->with(['super-admin', 'admin']);

test('an unknown template is rejected', function () {
    $this->actingAs(homepageAdmin())
        ->patch(route('settings.company.homepage'), ['homepage_template' => 'nope', 'homepage_match_theme' => true])
        ->assertSessionHasErrors('homepage_template');
});

test('non-admins cannot change the homepage', function () {
    $user = User::factory()->create();
    $user->assignRole('sales');

    $this->actingAs($user)
        ->patch(route('settings.company.homepage'), ['homepage_template' => 'minimal', 'homepage_match_theme' => true])
        ->assertForbidden();
});

test('admins can preview a template, other signed-in users go to the dashboard', function () {
    $this->actingAs(homepageAdmin())
        ->get(route('home', ['preview' => 'minimal']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('template', 'minimal'));

    $user = User::factory()->create();
    $user->assignRole('sales');

    $this->actingAs($user)->get(route('home', ['preview' => 'minimal']))->assertRedirect(route('web.dashboard'));
    $this->actingAs(homepageAdmin())->get(route('home'))->assertRedirect(route('web.dashboard'));
});
