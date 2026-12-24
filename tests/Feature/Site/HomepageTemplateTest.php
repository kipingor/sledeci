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

test('the default template shows the standard Sledeci pages', function () {
    CompanySetting::current()->update(['homepage_template' => 'default']);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('welcome')->where('template', 'default')->where('company', null));

    foreach (['about', 'solutions', 'contact', 'careers.index'] as $route) {
        $this->get(route($route))->assertOk()->assertInertia(fn (Assert $page) => $page->where('company', null));
    }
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

test('a company template fills every public page from the onboarding answers', function () {
    CompanySetting::current()->update(['homepage_template' => 'business', 'company_email' => 'hello@autodev.test']);
    BusinessProfile::current()->update([
        'business_name' => 'Autodev',
        'description' => 'We build websites and apps.',
        'services' => ['Web design', 'Mobile apps'],
        'target_regions' => ['Nairobi'],
        'competitors' => ['Secret Rival'],
        'ideal_client' => 'Secret target',
    ]);

    foreach (['home', 'about', 'solutions', 'contact', 'careers.index'] as $route) {
        $this->get(route($route))
            ->assertOk()
            ->assertDontSee('Secret')
            ->assertInertia(fn (Assert $page) => $page
                ->where('company.name', 'Autodev')
                ->where('company.intro', 'We build websites and apps.')
                ->where('company.services', ['Web design', 'Mobile apps'])
                ->where('company.regions', ['Nairobi']));
    }

    $this->get(route('contact'))->assertInertia(fn (Assert $page) => $page->where('details.email', 'hello@autodev.test'));
});

test('a company name typed in settings wins over the onboarding answer', function () {
    CompanySetting::current()->update(['homepage_template' => 'minimal', 'company_name' => 'Autodev Africa']);
    BusinessProfile::current()->update(['business_name' => 'Autodev']);

    $this->get(route('about'))->assertInertia(fn (Assert $page) => $page->where('company.name', 'Autodev Africa'));
});

test('a new install starts on the business website once onboarding is finished', function () {
    // The migrations ran on an empty database, like a new install.
    expect(CompanySetting::current()->homepage_template)->toBe('business');

    BusinessProfile::current()->forceFill(['onboarding_completed_at' => null])->save();
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('template', 'default')->where('company', null));

    BusinessProfile::current()->forceFill(['onboarding_completed_at' => now()])->save();
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('template', 'business'));
});
