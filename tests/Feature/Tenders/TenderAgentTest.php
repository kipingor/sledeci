<?php

use App\Jobs\AnalyzeTenderJob;
use App\Jobs\DraftTenderBidJob;
use App\Models\BusinessProfile;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderAgentNotification;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\MakerCheckerService;
use App\Services\Tender\TenderAgentService;
use App\Services\Tender\TenderScout;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

function ppipRecord(array $overrides = []): array
{
    return array_merge([
        'id' => 101,
        'ocid' => 'ocds-1-101',
        'tender_ref' => 'MOH/ICT/001/2026',
        'title' => 'Supply and installation of network equipment',
        'close_at' => now()->addDays(20)->toIso8601String(),
        'is_agpo' => false,
        'terminated' => false,
        'tender_fee' => 0,
        'procurement_category' => ['title' => 'Goods'],
        'procurement_method' => ['title' => 'Open Tender'],
        'submission_methods' => [['title' => 'Written (Physical/Hard Copy)']],
        'pe' => ['name' => 'Ministry of Health'],
        'documents' => [['type' => ['title' => 'Tender Document'], 'path' => '/storage/Documents/moh-001.pdf']],
        // The portal ships the officer's personal details: they must never be stored.
        'created_by' => ['name' => 'Jane Officer', 'phone' => '+254700000001', 'email' => 'jane@example.go.ke', 'id_number' => '12345678'],
    ], $overrides);
}

function fakePpip(array $records): void
{
    Http::fake([
        'tenders.go.ke/api/active-tenders*' => Http::response(['data' => $records, 'last_page' => 1]),
        'tenders.go.ke/storage/*' => Http::response('%PDF-1.4 tender text'),
    ]);
}

function fakeAi(): void
{
    $ai = Mockery::mock(AiClientInterface::class);
    $ai->shouldReceive('chat')->andReturnUsing(fn ($prompt) => str_contains($prompt, 'office furniture')
        ? '{"score": 20, "reasons": ["Furniture is not something you sell"]}'
        : 'Sure: {"score": 85, "reasons": ["Matches your network installation work"]}');
    app()->instance(AiClientInterface::class, $ai);
}

beforeEach(function () {
    Notification::fake();
    Queue::fake();
    Storage::fake('private');

    $this->owner = User::factory()->create();
    $this->owner->assignRole('admin');

    BusinessProfile::current()->forceFill([
        'completed_by' => $this->owner->id,
        'tenders_enabled' => true,
        'services' => ['Network installation', 'Software development'],
        'target_regions' => ['Nairobi'],
        'tender_sources' => ['PPIP (tenders.go.ke)'],
        'certifications' => ['NCA 4'],
    ])->save();
});

test('the agent keeps fitting tenders, dismisses weak ones and never stores officer details', function () {
    fakeAi();
    fakePpip([
        ppipRecord(),
        ppipRecord(['id' => 102, 'ocid' => 'ocds-1-102', 'title' => 'Supply of office furniture and network cabling']),
        ppipRecord(['id' => 103, 'ocid' => 'ocds-1-103', 'title' => 'Network upgrade', 'close_at' => now()->addDays(2)->toIso8601String()]),
        ppipRecord(['id' => 104, 'ocid' => 'ocds-1-104', 'title' => 'Network cabling for youth', 'is_agpo' => true]),
        ppipRecord(['id' => 105, 'ocid' => 'ocds-1-105', 'title' => 'Construction of a footbridge']),
    ]);

    $result = app(TenderScout::class)->run();

    expect($result)->toMatchArray(['status' => 'ok', 'scored' => 2, 'found' => 1]);

    $found = Tender::where('external_ref', 'ppip:ocds-1-101')->firstOrFail();
    expect($found->status)->toBe('found')
        ->and($found->owner_id)->toBe($this->owner->id)
        ->and($found->issuer)->toBe('Ministry of Health')
        ->and($found->fit_score)->toBe(85)
        ->and($found->fit_reasons)->toBe(['Matches your network installation work'])
        ->and($found->metadata['submission'])->toBe('Written (Physical/Hard Copy)')
        ->and($found->document_path)->not->toBeNull();
    Storage::disk('private')->assertExists($found->document_path);

    expect(Tender::where('external_ref', 'ppip:ocds-1-102')->value('status'))->toBe('dismissed')
        ->and(Tender::whereIn('external_ref', ['ppip:ocds-1-103', 'ppip:ocds-1-104', 'ppip:ocds-1-105'])->count())->toBe(0);

    $stored = json_encode(Tender::all()->toArray());
    expect($stored)->not->toContain('+254700000001')->not->toContain('12345678')->not->toContain('jane@example');

    Queue::assertPushed(AnalyzeTenderJob::class, 1);
    Notification::assertSentTo($this->owner, TenderAgentNotification::class, fn ($n) => $n->kind === 'digest');
});

test('a tender already seen is not scored again', function () {
    fakeAi();
    fakePpip([ppipRecord()]);

    app(TenderScout::class)->run();
    $second = app(TenderScout::class)->run();

    expect($second['scored'])->toBe(0)->and(Tender::count())->toBe(1);
});

test('without an AI key the agent pauses and tells the owner', function () {
    app()->instance(AiClientInterface::class, new NullOpenAIClient);
    Http::fake();

    expect(app(TenderScout::class)->run()['status'])->toBe('no_ai');

    Http::assertNothingSent();
    Notification::assertSentTo($this->owner, TenderAgentNotification::class, fn ($n) => $n->kind === 'paused');
});

test('a portal failure alerts the owner instead of failing silently', function () {
    fakeAi();
    Http::fake(['tenders.go.ke/*' => Http::response('Server error', 500)]);

    expect(app(TenderScout::class)->run()['status'])->toBe('source_failed');

    Notification::assertSentTo($this->owner, TenderAgentNotification::class, fn ($n) => $n->kind === 'failed');
});

test('the agent waits out the portal rate limit instead of giving up', function () {
    Sleep::fake();
    fakeAi();
    Http::fake(['tenders.go.ke/api/*' => Http::sequence()
        ->push(['data' => [ppipRecord()], 'last_page' => 2])
        ->push('Too Many Attempts.', 429, ['Retry-After' => '18'])
        ->push(['data' => [ppipRecord(['id' => 102, 'ocid' => 'ocds-1-102'])], 'last_page' => 2]),
        'tenders.go.ke/storage/*' => Http::response('%PDF-1.4 tender text'),
    ]);

    expect(app(TenderScout::class)->run())->toMatchArray(['status' => 'ok', 'scored' => 2]);
    Sleep::assertSlept(fn ($duration) => (int) $duration->totalSeconds === 19);
});

test('agent alerts are queued so a mail failure cannot stop the agent', function () {
    expect(new TenderAgentNotification('digest', 'x', []))->toBeInstanceOf(ShouldQueue::class);
});

test('the agent does nothing while tenders are switched off', function () {
    BusinessProfile::current()->update(['tenders_enabled' => false]);
    Http::fake();

    expect(app(TenderScout::class)->run()['status'])->toBe('not_ready');
    Http::assertNothingSent();
});

test('owners get reminders 7 and 2 days before a tender they work on closes', function () {
    app()->instance(AiClientInterface::class, new NullOpenAIClient);
    foreach ([7, 2, 5] as $days) {
        Tender::create(['owner_id' => $this->owner->id, 'title' => "Closes in {$days}", 'status' => 'drafting', 'submission_deadline' => now()->addDays($days)->toDateString()]);
    }

    app(TenderScout::class)->sendDeadlineReminders();

    Notification::assertSentToTimes($this->owner, TenderAgentNotification::class, 2);
});

test('pursue moves a found tender into the bid flow and starts drafting; dismiss hides it', function () {
    $pursued = Tender::create(['owner_id' => $this->owner->id, 'title' => 'A', 'status' => 'found']);
    $dismissed = Tender::create(['owner_id' => $this->owner->id, 'title' => 'B', 'status' => 'found']);

    $this->actingAs($this->owner)->post(route('web.tenders.pursue', $pursued))->assertRedirect();
    $this->actingAs($this->owner)->post(route('web.tenders.dismiss', $dismissed))->assertRedirect();

    expect($pursued->fresh()->status)->toBe('reviewing')->and($dismissed->fresh()->status)->toBe('dismissed');
    Queue::assertPushed(DraftTenderBidJob::class, fn ($job) => $job->tender->is($pursued));

    $this->actingAs($this->owner)->get(route('web.tenders.index'))
        ->assertInertia(fn ($page) => $page->where('tenders.meta.total', 1));
});

test('another user cannot pursue someone else\'s tender', function () {
    $tender = Tender::create(['owner_id' => $this->owner->id, 'title' => 'A', 'status' => 'found']);
    $other = User::factory()->create();
    $other->assignRole('sales');

    $this->actingAs($other)->post(route('web.tenders.pursue', $tender))->assertForbidden();
    expect($tender->fresh()->status)->toBe('found');
});

test('drafting writes the four bid documents and tells the owner', function () {
    fakeAi();
    $tender = Tender::create(['owner_id' => $this->owner->id, 'title' => 'A', 'status' => 'reviewing', 'analysis_status' => 'completed']);

    (new DraftTenderBidJob($tender))->handle(app(TenderAgentService::class), app(MakerCheckerService::class));

    expect(array_column($tender->fresh()->generated_documents, 'type'))->toBe(DraftTenderBidJob::DOCUMENTS)
        ->and($tender->fresh()->status)->toBe('drafting');
    Notification::assertSentTo($this->owner, TenderAgentNotification::class, fn ($n) => $n->kind === 'drafted');
});

test('analysis without an AI key is marked failed instead of saving stock text', function () {
    app()->instance(AiClientInterface::class, new NullOpenAIClient);
    $tender = Tender::create(['owner_id' => $this->owner->id, 'title' => 'A', 'analysis_status' => 'pending']);

    app(TenderAgentService::class)->analyze($tender);

    expect($tender->fresh()->analysis_status)->toBe('failed')->and($tender->fresh()->ai_analysis)->toBeNull();
});

test('admins can change the tender agent settings', function () {
    BusinessProfile::current()->update(['tender_sources' => null]);

    $this->actingAs($this->owner)->patch(route('settings.tender-agent.update'), [
        'tenders_enabled' => true,
        'services' => [' Network installation ', ''],
        'certifications' => ['AGPO (youth)'],
        'tender_daily_limit' => 5,
        'tender_min_days' => 3,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $profile = BusinessProfile::current();
    expect($profile->services)->toBe(['Network installation'])
        ->and($profile->tender_daily_limit)->toBe(5)
        ->and($profile->tender_sources)->not->toBeEmpty()
        ->and($profile->readyFor('tender'))->toBeTrue();
});

function tenderNote(User $user): ?array
{
    return app(DailyBriefingService::class)->tenderSearch($user);
}

test('the dashboard says no tenders matched only after a search finished today', function () {
    $this->travelTo(Carbon::parse('2026-12-23 05:00', 'Africa/Nairobi'));
    expect(tenderNote($this->owner)['tone'])->toBe('info');

    $this->travelTo(Carbon::parse('2026-12-23 07:00', 'Africa/Nairobi'));
    expect(tenderNote($this->owner))->tone->toBe('problem')->text->toContain('has not run today');

    fakeAi();
    fakePpip([ppipRecord(['title' => 'Supply of office furniture and network cabling'])]);
    app(TenderScout::class)->run();
    expect(tenderNote($this->owner))->tone->toBe('none')
        ->text->toBe('No tenders matched your criteria today. The search finished at 07:00; 1 was looked at closely and scored too low.')
        ->href->toContain('status=dismissed');

    // Yesterday's result is not today's.
    $this->travelTo(Carbon::parse('2026-12-24 07:00', 'Africa/Nairobi'));
    expect(tenderNote($this->owner)['tone'])->toBe('problem');
});

test('the dashboard keeps today\'s matches after a second run finds nothing new', function () {
    $this->travelTo(Carbon::parse('2026-12-23 07:00', 'Africa/Nairobi'));
    fakeAi();
    fakePpip([ppipRecord()]);
    app(TenderScout::class)->run();
    app(TenderScout::class)->run();

    expect(tenderNote($this->owner))->tone->toBe('found')->text->toBe('1 new tender matches your criteria today.');
});

test('a tender search that went wrong is never shown as no matches', function (Closure $break, string $expected) {
    $this->travelTo(Carbon::parse('2026-12-23 07:00', 'Africa/Nairobi'));
    fakeAi();
    $break();
    try {
        app(TenderScout::class)->run();
    } catch (RuntimeException) {
        // The crash case: the error still reaches the queue.
    }

    expect(tenderNote($this->owner))->tone->toBe('problem')->text->toContain($expected);
})->with([
    'portal down' => [fn () => Http::fake(['tenders.go.ke/*' => Http::response('', 500)]), 'could not be read'],
    'portal empty' => [fn () => fakePpip([]), 'empty list'],
    'no AI key' => [fn () => app()->instance(AiClientInterface::class, new NullOpenAIClient), 'no AI key'],
    'AI not answering' => [function () {
        fakePpip([ppipRecord()]);
        $ai = Mockery::mock(AiClientInterface::class);
        $ai->shouldReceive('chat')->andThrow(new RuntimeException('down'));
        app()->instance(AiClientInterface::class, $ai);
    }, 'could not score 1 of'],
    'crash' => [function () {
        fakePpip([ppipRecord()]);
        Tender::creating(fn () => throw new RuntimeException('database gone'));
    }, 'stopped with an error'],
]);

test('a search killed half way stops reading as running', function () {
    $this->travelTo(Carbon::parse('2026-12-23 06:00', 'Africa/Nairobi'));
    BusinessProfile::current()->update(['tender_last_run' => ['status' => 'running', 'at' => now()->toIso8601String()]]);

    expect(tenderNote($this->owner)['tone'])->toBe('info');
    $this->travel(31)->minutes();
    expect(tenderNote($this->owner)['text'])->toContain('stopped with an error');
});

test('the tender note is hidden when the agent is off and from staff who do not run it', function () {
    $sales = User::factory()->create();
    $sales->assignRole('sales');
    expect(tenderNote($sales))->toBeNull();

    BusinessProfile::current()->update(['tenders_enabled' => false]);
    expect(tenderNote($this->owner))->toBeNull();
});

test('a won tender becomes a project in the same currency, once', function () {
    $tender = Tender::create([
        'owner_id' => $this->owner->id, 'title' => 'Classroom block', 'status' => 'won',
        'estimated_value' => 4500000, 'currency' => 'KES', 'approval_status' => 'not_required',
    ]);

    $this->actingAs($this->owner)->postJson("/tenders/{$tender->id}/convert-to-project")->assertOk();
    $project = $tender->refresh()->project;

    expect($project->currency)->toBe('KES')->and((float) $project->budget)->toBe(4500000.0);
    $this->postJson("/tenders/{$tender->id}/convert-to-project")->assertStatus(422);
});
