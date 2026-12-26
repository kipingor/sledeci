<?php

use App\Mail\ProposalMail;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\Lead;
use App\Models\Proposal;
use App\Models\User;
use App\Services\AI\AiClientInterface;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\Proposal\CallProposals;
use App\Support\DraftGaps;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    $this->seller = User::factory()->create();
    $this->seller->assignRole('sales');
    $this->lead = Lead::factory()->create(['title' => 'Factory rewiring', 'status' => 'qualified', 'owner_id' => $this->seller->id, 'created_by' => $this->seller->id,
        'metadata' => ['contact_email' => 'buyer@example.com']]);
    BusinessProfile::current()->forceFill(['business_name' => 'Umeme Works', 'description' => 'Electrical work', 'services' => ['Rewiring'],
        'tone_of_voice' => 'Plain', 'proposals_enabled' => true, 'onboarding_completed_at' => now()])->save();
});

function logCall(array $with = []): Activity
{
    $call = Activity::create($with + ['lead_id' => test()->lead->id, 'user_id' => test()->seller->id, 'type' => 'call',
        'description' => 'They want 3 halls rewired before the audit in March. Power can only be off on Sundays.']);
    $call->forceFill(['created_at' => now()->subMinutes(20), 'updated_at' => now()->subMinutes(20)])->saveQuietly();

    return $call;
}

function aiWrites(string $text, int $times = 1): void
{
    test()->mock(AiClientInterface::class)->shouldReceive('chat')->times($times)->andReturn($text);
}

const PROPOSAL = "## What you need\n\nYou want 3 halls rewired before March, with power off only on Sundays, so that your work can go on during the week without a stop. ".
    "We will survey each hall first and agree the order with you.\n\n## Price\n\n[price and payment terms]";

test('a finished call becomes one draft proposal', function () {
    logCall();
    aiWrites(PROPOSAL);

    expect(app(CallProposals::class)->run())->toBe(1)->and(app(CallProposals::class)->run())->toBe(0)
        ->and(Proposal::sole())->status->toBe('draft')->title->toBe('Factory rewiring')->content->toBe(PROPOSAL)
        ->and(collect(app(DailyBriefingService::class)->attention($this->seller))->firstWhere('key', 'proposal_drafts')['count'])->toBe(1);

    // A discarded proposal is not written again for the same call.
    $this->actingAs($this->seller)->delete('/proposals/'.Proposal::sole()->id)->assertSessionHas('success');
    expect(app(CallProposals::class)->run())->toBe(0);
});

test('calls that need no proposal are left alone', function (array $call) {
    logCall($call);
    aiWrites('', 0);

    expect(app(CallProposals::class)->run())->toBe(0);
})->with([
    'short notes' => [['description' => 'Rang, will ring back']],
    'not interested' => [['outcome' => 'not_interested']],
    'still to come' => [['scheduled_at' => '2030-01-01']],
    'a note' => [['type' => 'note']],
]);

test('it writes nothing when switched off or the lead is closed, and does not repeat a failure', function () {
    logCall();
    aiWrites('Sorry', 1);
    BusinessProfile::current()->update(['proposals_enabled' => false]);
    expect(app(CallProposals::class)->run())->toBe(0);
    BusinessProfile::current()->update(['proposals_enabled' => true]);
    $this->lead->update(['status' => 'lost']);
    expect(app(CallProposals::class)->run())->toBe(0);

    $this->lead->update(['status' => 'qualified']);
    app(CallProposals::class)->run();
    app(CallProposals::class)->run();
    expect(AuditLog::where('event', 'proposal_failed')->count())->toBe(1)->and(Proposal::count())->toBe(0);
});

test('numbers and claims that are not in the facts become gaps', function () {
    $marked = DraftGaps::mark("1. First\n## 2. Second\nWe rewire 3 halls in 14 days for KES 250,000 [start date]. We are certified. Licensed.", 'They want 3 halls. We are licensed.');

    expect($marked)->toBe("1. First\n## 2. Second\nWe rewire 3 halls in [check: 14] days for KES [check: 250,000] [start date]. We are [check: certified]. Licensed.")
        ->and(DraftGaps::first('See [our site](https://example.com)'))->toBeNull();
});

test('a proposal goes out once, only without gaps', function () {
    $p = Proposal::create(['lead_id' => $this->lead->id, 'title' => 'Rewiring', 'content' => PROPOSAL, 'status' => 'draft', 'generated_by_ai' => true]);
    $send = fn (string $content) => $this->actingAs($this->seller)->post("/proposals/{$p->id}/send", ['title' => 'Rewiring', 'content' => $content, 'email' => 'buyer@example.com']);

    $send(PROPOSAL)->assertSessionHas('error');
    Mail::assertNothingQueued();

    $send('We rewire it for KES 90,000.')->assertSessionHas('success');
    $send('Again')->assertStatus(409);
    Mail::assertQueued(ProposalMail::class, fn ($mail) => $mail->hasTo('buyer@example.com') && str_contains($mail->render(), 'Rewiring'));
    Mail::assertQueuedCount(1);
    expect($p->refresh())->status->toBe('sent')->sent_at->not->toBeNull()->content->toBe('We rewire it for KES 90,000.');
    $this->get("/proposals/{$p->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('people reach only proposals on their own leads', function () {
    $call = logCall();
    $p = Proposal::create(['lead_id' => $this->lead->id, 'title' => 'Rewiring', 'content' => 'Text', 'status' => 'draft', 'generated_by_ai' => true]);
    $other = User::factory()->create();
    $other->assignRole('sales');

    $this->actingAs($other)->get('/proposals')->assertOk()->assertInertia(fn ($page) => $page->has('drafts', 0)->has('calls', 0));
    $this->patch("/proposals/{$p->id}", ['title' => 'x', 'content' => 'x'])->assertForbidden();
    $this->post("/proposals/{$p->id}/send", ['title' => 'x', 'content' => 'x', 'email' => 'a@example.com'])->assertForbidden();
    $this->get("/proposals/{$p->id}/pdf")->assertForbidden();
    $this->post('/proposals', ['activity_id' => $call->id])->assertForbidden();
    $this->actingAs($this->seller)->get('/proposals')->assertInertia(fn ($page) => $page->has('drafts', 1)->where('drafts.0.email', 'buyer@example.com'));
});
