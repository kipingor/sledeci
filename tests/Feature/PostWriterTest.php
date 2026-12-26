<?php

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\MarketingPost;
use App\Models\User;
use App\Services\AI\AiClientInterface;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\PostWriter;

const GOOD_POST = 'Cables that run warm are a sign to act. Switch off the circuit and have it checked before you add a new machine.';

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    BusinessProfile::current()->forceFill(['business_name' => 'Umeme Works', 'description' => 'Electrical work since 2015', 'services' => ['Rewiring'],
        'ideal_client' => 'Factories', 'tone_of_voice' => 'Plain', 'marketing_enabled' => true, 'onboarding_completed_at' => now()])->save();
});

function aiPosts(string ...$posts): void
{
    test()->mock(AiClientInterface::class)->shouldReceive('chat')->times(count($posts))
        ->andReturn(...array_map(fn ($post) => json_encode(['post' => $post]), $posts));
}

test('one post is drafted a day and waits for a person', function () {
    aiPosts(GOOD_POST);

    expect(app(PostWriter::class)->run())->toBe('drafted')
        ->and(app(PostWriter::class)->run())->toBe('done_today')
        ->and(MarketingPost::sole())->status->toBe('draft')->body->toBe(GOOD_POST)
        ->and(collect(app(DailyBriefingService::class)->attention($this->admin))->firstWhere('key', 'marketing_posts')['count'])->toBe(1);
});

test('a post with a claim or number the profile does not make is thrown away', function (string $bad) {
    aiPosts($bad, $bad);

    expect(app(PostWriter::class)->run())->toBe('failed')->and(MarketingPost::count())->toBe(0);
})->with([
    'number' => GOOD_POST.' We helped 300 factories.',
    'approval' => GOOD_POST.' We are KRA approved.',
    'offer' => GOOD_POST.' Ask about our discount.',
    'gap' => GOOD_POST.' Call [phone number].',
]);

test('a number from the profile is fine and a bad first try is repeated once', function () {
    aiPosts('We guarantee it. '.GOOD_POST, GOOD_POST.' At it since 2015.');

    expect(app(PostWriter::class)->run())->toBe('drafted');
});

test('it writes nothing when switched off, not ready or when enough posts wait', function () {
    aiPosts();
    $profile = BusinessProfile::current();

    $profile->update(['marketing_enabled' => false]);
    expect(app(PostWriter::class)->run())->toBe('off');

    $profile->update(['marketing_enabled' => true, 'ideal_client' => null]);
    expect(app(PostWriter::class)->run())->toBe('not_ready');

    $profile->update(['ideal_client' => 'Factories']);
    foreach (range(1, PostWriter::MAX_WAITING) as $i) {
        MarketingPost::create(['body' => "Post {$i}"]);
    }
    expect(app(PostWriter::class)->draft())->toBe('enough_waiting');
});

test('a person edits, then marks a post as posted or skips it', function () {
    [$one, $two] = [MarketingPost::create(['body' => 'One']), MarketingPost::create(['body' => 'Two'])];
    $this->actingAs($this->admin)->patch("/marketing/{$one->id}", ['status' => 'posted', 'body' => 'One, edited'])->assertSessionHas('success');
    $this->patch("/marketing/{$one->id}", ['status' => 'skipped'])->assertSessionHas('error');
    $this->patch("/marketing/{$two->id}", ['status' => 'skipped'])->assertSessionHas('success');

    $this->get('/marketing')->assertOk()->assertInertia(fn ($page) => $page->has('drafts', 0)->has('posted', 1)->where('posted.0.body', 'One, edited'));
    expect(AuditLog::whereIn('event', ['post_posted', 'post_skipped'])->count())->toBe(2);
});

test('only administrators see the posts', function () {
    $sales = User::factory()->create();
    $sales->assignRole('sales');

    $this->actingAs($sales)->get('/marketing')->assertForbidden();
    $this->post('/marketing')->assertForbidden();
});
