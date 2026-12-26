<?php

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\ContactMessage;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\MorningBriefNotification;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\Dashboard\MorningBriefService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\Payment;

beforeEach(function () {
    Notification::fake();
    Http::fake(['*' => Http::response('', 500)]);
    $this->travelTo(now('Africa/Nairobi')->setDate(2026, 12, 28)->setTime(7, 0, 5));
    $this->owner = User::factory()->create();
    $this->owner->assignRole('admin');
    BusinessProfile::current()->forceFill(['completed_by' => $this->owner->id])->save();
    app()->instance(AiClientInterface::class, new NullOpenAIClient);
});

function briefAi(string $answer): object
{
    $seen = new stdClass;
    $seen->prompt = null;
    $ai = Mockery::mock(AiClientInterface::class);
    $ai->shouldReceive('chat')->andReturnUsing(function ($prompt) use ($seen, $answer) {
        $seen->prompt = $prompt;

        return $answer;
    });
    app()->instance(AiClientInterface::class, $ai);

    return $seen;
}

function sendBrief(): string
{
    return app(MorningBriefService::class)->send(app(DailyBriefingService::class));
}

function briefFor(User $user): ?array
{
    return app(DailyBriefingService::class)->forUser($user)['brief'];
}

function briefKeys(array $brief): array
{
    return array_map(fn ($lines) => array_column($lines, 'key'), $brief['sections']);
}

/** A late invoice and a tender to decide on: two lines to choose between. */
function twoWorries(User $owner): void
{
    $client = User::factory()->create(['name' => 'Acme Builders']);
    Invoice::factory()->create(['client_id' => $client->id, 'status' => 'issued', 'currency' => 'KES', 'total' => 80000, 'due_date' => today()->subDays(12)]);
    Tender::create(['owner_id' => $owner->id, 'currency' => 'KES', 'status' => 'found', 'title' => 'Fibre for county offices', 'submission_deadline' => today()->addDays(20)]);
}

test('it reports what came in and what closed since yesterday at 07:00, and nothing older', function () {
    $old = ['created_at' => now()->subHours(25)];
    Lead::factory()->create(['title' => 'Old lead', 'status' => 'new', ...$old]);
    Lead::factory()->create(['title' => 'New lead', 'status' => 'new', 'created_at' => now()->subHours(23)]);
    ContactMessage::create(['name' => 'Jane', 'email' => 'j@example.com', 'subject' => 'Hi', 'message' => 'Hello']);
    $invoice = Invoice::factory()->create(['status' => 'issued', 'currency' => 'KES', 'total' => 9000, 'due_date' => today()->addMonth()]);
    Payment::factory()->count(2)->create(['invoice_id' => $invoice->id, 'amount' => 1500, 'currency' => 'KES', 'created_at' => now()]);

    // A deal won long ago and only edited today is not news.
    $edited = Opportunity::factory()->create(['stage' => 'closed_won', 'title' => 'Edited', ...$old]);
    $edited->update(['title' => 'Edited today']);
    $deal = Opportunity::factory()->create(['stage' => 'negotiation', 'title' => 'Solar for a school', ...$old]);
    $deal->update(['stage' => 'closed_won']);
    $tender = Tender::create(['owner_id' => $this->owner->id, 'title' => 'Bridge works', 'currency' => 'KES', 'status' => 'submitted']);
    $tender->update(['status' => 'won']);

    $sections = collect(briefFor($this->owner)['sections'])->map(fn ($lines) => collect($lines)->keyBy('key'));

    expect($sections['came_in']['payments']['text'])->toBe('KES 3,000 received in 2 payments')
        ->and($sections['came_in']['leads']['detail'])->toContain('New lead')->not->toContain('Old lead')
        ->and($sections['came_in'])->toHaveKey('messages')
        ->and($sections['closed']['deals_won'])->toMatchArray(['text' => '1 deal won', 'detail' => 'Solar for a school'])
        ->and($sections['closed'])->toHaveKey('tenders_won');
});

test('late money is a risk with its total and largest debtor, and a found tender is a decision', function () {
    twoWorries($this->owner);

    $brief = briefFor($this->owner);

    expect(briefKeys($brief)['at_risk'])->toBe(['late_invoices'])
        ->and($brief['sections']['at_risk'][0]['text'])->toBe('1 invoice is late and not paid, KES 80,000 in total')
        ->and($brief['sections']['at_risk'][0]['detail'])->toBe('Largest: Acme Builders, KES 80,000, 12 days late')
        ->and(briefKeys($brief)['decide'])->toBe(['new_tenders', 'invoice_reminders'])
        ->and($brief['first']['key'])->toBe('late_invoices');
});

test('only administrators see the brief or can switch its email', function () {
    $sales = User::factory()->create();
    $sales->assignRole('sales');

    expect(briefFor($sales))->toBeNull();
    $this->actingAs($sales)->patch('/dashboard/morning-brief', ['enabled' => false])->assertForbidden();
    expect(BusinessProfile::current()->morning_brief_enabled)->toBeTrue();

    $this->actingAs($this->owner)->from('/dashboard')->patch('/dashboard/morning-brief', ['enabled' => false])->assertRedirect('/dashboard');
    expect(sendBrief())->toBe('skipped');
    Notification::assertNothingSent();
});

test('the AI picks where to start without seeing any names, and the choice is logged', function () {
    twoWorries($this->owner);
    $seen = briefAi('{"key": "new_tenders", "why": "It closes soon."}');

    expect(sendBrief())->toBe('sent')
        ->and($seen->prompt)->toContain('late_invoices')->not->toContain('Acme')->not->toContain('Fibre');

    Notification::assertSentTo($this->owner, MorningBriefNotification::class, fn ($n) => $n->subject === 'Your morning brief: 2 things to decide, 1 at risk'
        && str_contains($n->lines[0], '1 tender to pursue or dismiss. It closes soon.')
        && str_contains(implode("\n", $n->lines), 'Acme Builders'));
    expect(AuditLog::where('event', 'agent_morning_brief')->sole()->new_values)->toMatchArray(['start_with' => 'new_tenders', 'chosen_by' => 'ai'])
        ->and(briefFor($this->owner)['first'])->toMatchArray(['key' => 'new_tenders', 'why' => 'It closes soon.']);

    // Once the tenders are dealt with, or the next morning comes, the choice no longer stands.
    $this->travel(1)->days();
    expect(briefFor($this->owner)['first']['key'])->toBe('late_invoices');
    $this->travelBack();
});

test('an AI answer with an invented number or an unknown line falls back to the rules', function (string $answer) {
    twoWorries($this->owner);
    briefAi($answer);

    expect(sendBrief())->toBe('sent')
        ->and(AuditLog::where('event', 'agent_morning_brief')->sole()->new_values)->toMatchArray(['start_with' => 'late_invoices', 'chosen_by' => 'rules']);
})->with([
    '{"key": "new_tenders", "why": "It is worth KES 5,000,000."}',
    '{"key": "sack_everyone", "why": "Saves money."}',
    'I cannot help with that.',
]);

test('text written by strangers cannot put links or formatting in the email', function () {
    Lead::factory()->create(['title' => '[Pay now](https://evil.example/x) **urgent** www.evil.example', 'status' => 'new']);
    sendBrief();

    Notification::assertSentTo($this->owner, MorningBriefNotification::class, function ($n) {
        $body = implode("\n", $n->lines);

        return str_contains($body, 'urgent') && ! str_contains($body, 'evil.example') && ! str_contains($body, '](') && ! str_contains($body, '**urgent');
    });
});

test('a quiet morning says so, and a tender search that failed is never reported as quiet', function () {
    sendBrief();
    BusinessProfile::current()->update(['tenders_enabled' => true, 'services' => ['x'], 'target_regions' => ['x'], 'tender_sources' => ['x'],
        'tender_last_run' => ['status' => 'source_failed', 'at' => now()->toIso8601String()]]);
    sendBrief();

    $subjects = Notification::sent($this->owner, MorningBriefNotification::class)->pluck('subject')->all();
    expect($subjects)->toBe(['Your morning brief: nothing needs you today', 'Your morning brief: 0 things to decide, 1 at risk']);
});
