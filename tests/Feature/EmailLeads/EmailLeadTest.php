<?php

use App\Jobs\ScanEmailLeadsJob;
use App\Models\BusinessProfile;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailSuggestion;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\User;
use App\Notifications\EmailLeadNotification;
use App\Services\AI\AiClientInterface;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\EmailLeads\EmailLeadScout;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;

function mailItem(string $id, string $from, string $to, string $subject = 'Hello', int $daysAgo = 1): array
{
    return [
        'messageId' => $id, 'folderId' => '9', 'fromAddress' => $from, 'toAddress' => $to, 'sender' => 'Sender '.$id,
        'subject' => $subject, 'summary' => 'Start of '.$id, 'receivedTime' => (string) now()->subDays($daysAgo)->getTimestampMs(),
    ];
}

function mailbox(array $messages, string $html = '<div>Please quote for <b>booking software</b>.<br>Call 0712 345 678</div><script>alert(1)</script><p>&lt;img src=x onerror=alert(2)&gt;</p>'): void
{
    Http::fake([
        'accounts.zoho.com/*' => Http::response(['access_token' => 'tok']),
        'mail.zoho.com/api/accounts' => Http::response(['data' => [[
            'accountId' => '123', 'primaryEmailAddress' => 'me@mybiz.co.ke',
            'sendMailDetails' => [['fromAddress' => 'me.personal@gmail.com']],
        ]]]),
        'mail.zoho.com/api/accounts/123/messages/view*' => Http::response(['data' => $messages]),
        'mail.zoho.com/api/accounts/123/folders/9/messages/*/content' => Http::response(['data' => ['content' => $html]]),
    ]);
}

/** Screens every email in, unless told otherwise, and records the prompts. */
function mailAi(string $screen = '{"numbers": [1,2,3,4,5]}', string $read = ''): object
{
    $log = (object) ['prompts' => []];
    $read = $read ?: '{"is_lead": true, "title": "Booking software for Acme", "summary": "Wants a quote.", "reason": "Asks for a price.", "contact_name": "Mary Wanjiru", "company": "Acme Hotel", "phone": "0712 345 678"}';
    $ai = Mockery::mock(AiClientInterface::class);
    $ai->shouldReceive('chat')->andReturnUsing(function ($prompt) use ($log, $screen, $read) {
        $log->prompts[] = $prompt;

        return str_contains($prompt, 'You look through') ? $screen : $read;
    });
    app()->instance(AiClientInterface::class, $ai);

    return $log;
}

function suggestion(array $values = []): EmailSuggestion
{
    return EmailSuggestion::create([
        'zoho_message_id' => 'm1', 'status' => 'suggested', 'direction' => 'inbound', 'mailbox' => 'me@mybiz.co.ke',
        'contact_email' => 'mary@acme.co.ke', 'contact_name' => 'Mary Wanjiru', 'contact_company' => 'Acme Hotel', 'contact_phone' => '0712 345 678',
        'subject' => 'Quote please', 'body' => "Please quote.\n<img src=x onerror=alert(1)>", 'title' => 'Booking software for Acme',
        'summary' => 'Wants a quote.', 'reason' => 'Asks for a price.', 'message_at' => now()->subDay(), ...$values,
    ]);
}

beforeEach(function () {
    Notification::fake();
    Queue::fake();
    Cache::flush();
    $this->owner = User::factory()->create();
    $this->owner->assignRole(Role::findOrCreate('super-admin', 'web'));
    BusinessProfile::current()->forceFill([
        'business_name' => 'My Biz', 'services' => ['Booking software'], 'email_leads_enabled' => true,
        'onboarding_completed_at' => now(), 'completed_by' => $this->owner->id,
    ])->save();
    config(['mail.from.address' => 'app@sledeci-mail.example', 'services.zoho_mail' => [
        'client_id' => 'id', 'client_secret' => 'secret', 'refresh_token' => 'refresh', 'account_id' => '123',
        'accounts_url' => 'https://accounts.zoho.com', 'api_url' => 'https://mail.zoho.com',
    ]]);
});

test('received and sent emails are suggested once, and nothing is created', function () {
    mailAi();
    mailbox([
        mailItem('in', 'mary@acme.co.ke', '&quot;Me&quot;&lt;me@mybiz.co.ke&gt;', 'Quote please'),
        mailItem('again', 'mary@acme.co.ke', 'me@mybiz.co.ke'),
        mailItem('out', 'me.personal@gmail.com', '&quot;Colleague&quot;&lt;staff@mybiz.co.ke&gt;,&quot;Otieno, John&quot;&lt;John@Beta.co.ke&gt;', 'Our offer'),
    ]);

    expect(app(EmailLeadScout::class)->run())->toBe(['status' => 'ok', 'checked' => 3, 'suggested' => 2]);

    $in = EmailSuggestion::firstWhere('zoho_message_id', 'in');
    expect($in->status)->toBe('suggested')
        ->and($in->direction)->toBe('inbound')
        ->and($in->contact_company)->toBe('Acme Hotel')
        ->and($in->contact_phone)->toBe('0712 345 678')
        ->and($in->body)->toContain("booking software.\nCall 0712 345 678")->not->toContain('alert(1)');
    expect(EmailSuggestion::firstWhere('zoho_message_id', 'out')->only(['direction', 'contact_email', 'mailbox']))
        ->toBe(['direction' => 'outbound', 'contact_email' => 'john@beta.co.ke', 'mailbox' => 'me.personal@gmail.com']);
    expect(EmailSuggestion::firstWhere('zoho_message_id', 'again')->status)->toBe('ignored');
    expect(Lead::count())->toBe(0)->and(Email::count())->toBe(0);
    Notification::assertSentToTimes($this->owner, EmailLeadNotification::class, 1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'includesent=true') && str_contains($r->url(), 'includeto=true'));

    expect(app(EmailLeadScout::class)->run())->toBe(['status' => 'ok', 'checked' => 0, 'suggested' => 0]);
    Notification::assertSentToTimes($this->owner, EmailLeadNotification::class, 1);
});

test('internal, automated, old and already known mail never reaches the AI, and no content is kept', function () {
    $ai = mailAi();
    Lead::create(['title' => 'Open', 'type' => 'conversation', 'status' => 'new', 'created_by' => $this->owner->id, 'metadata' => ['contact_email' => 'known@acme.co.ke']]);
    suggestion(['zoho_message_id' => 'old', 'status' => 'dismissed', 'contact_email' => 'friend@gmail.com']);
    mailbox([
        mailItem('1', 'staff@mybiz.co.ke', 'me@mybiz.co.ke'),
        mailItem('2', 'no-reply@bank.co.ke', 'me@mybiz.co.ke'),
        mailItem('3', 'app@sledeci-mail.example', 'me@mybiz.co.ke'),
        mailItem('4', 'known@acme.co.ke', 'me@mybiz.co.ke'),
        mailItem('5', 'friend@gmail.com', 'me@mybiz.co.ke'),
        mailItem('6', 'late@acme.co.ke', 'me@mybiz.co.ke', daysAgo: 9),
    ]);

    expect(app(EmailLeadScout::class)->run())->toBe(['status' => 'ok', 'checked' => 5, 'suggested' => 0]);
    expect($ai->prompts)->toBe([])
        ->and(EmailSuggestion::where('status', 'ignored')->count())->toBe(5)
        ->and(EmailSuggestion::where('status', 'ignored')->whereNotNull('subject')->exists())->toBeFalse();
});

test('emails the AI could not judge are tried again', function () {
    mailbox([mailItem('in', 'mary@acme.co.ke', 'me@mybiz.co.ke')]);

    mailAi(screen: 'Sorry, I cannot help.');
    expect(app(EmailLeadScout::class)->run()['status'])->toBe('incomplete')->and(EmailSuggestion::count())->toBe(0);
    mailAi(read: 'Hmm.');
    expect(app(EmailLeadScout::class)->run()['status'])->toBe('incomplete')->and(EmailSuggestion::count())->toBe(0);
    mailAi(read: '{"is_lead": false}');
    expect(app(EmailLeadScout::class)->run()['status'])->toBe('ok')->and(EmailSuggestion::sole()->status)->toBe('ignored');
});

test('it reads nothing while switched off, and says when the mailbox fails', function () {
    mailAi();
    Http::fake(['*' => Http::response('', 500)]);
    expect(app(EmailLeadScout::class)->run())->toBe(['status' => 'mail_failed'])
        ->and(BusinessProfile::current()->email_leads_last_run['status'])->toBe('mail_failed');

    BusinessProfile::current()->update(['email_leads_enabled' => false]);
    $sent = Http::recorded()->count();
    expect(app(EmailLeadScout::class)->run())->toBe(['status' => 'off'])->and(Http::recorded()->count())->toBe($sent);
});

test('turning an email into a lead keeps the details and the email, safely and once', function () {
    $s = suggestion();
    expect(collect(app(DailyBriefingService::class)->attention($this->owner))->firstWhere('key', 'email_leads')['count'])->toBe(1);

    $this->actingAs($this->owner)->post("/email-leads/{$s->id}/convert", ['as' => 'lead'])->assertRedirect(route('web.leads.show', Lead::sole()));

    $lead = Lead::sole();
    $email = Email::sole();
    expect($lead->title)->toBe('Booking software for Acme')
        ->and($lead->status->value)->toBe('new')
        ->and($lead->metadata['contact_phone'])->toBe('0712 345 678')
        ->and($lead->owner_id)->toBe($this->owner->id)
        ->and(Contact::sole()->lead_id)->toBe($lead->id)
        ->and($email->lead_id)->toBe($lead->id)
        ->and($email->from)->toBe('mary@acme.co.ke')
        ->and($email->received_at)->not->toBeNull()
        ->and($email->body)->not->toContain('<img')
        ->and($s->fresh()->only(['status', 'lead_id', 'body']))->toBe(['status' => 'converted', 'lead_id' => $lead->id, 'body' => null]);

    $this->get(route('web.leads.show', $lead))->assertOk()->assertInertia(fn ($p) => $p->where('lead.emails.0.subject', 'Quote please'));
    $this->post("/email-leads/{$s->id}/convert", ['as' => 'lead'])->assertStatus(422);
    expect(Lead::count())->toBe(1);
});

test('turning a sent email into an opportunity links it to a qualified lead', function () {
    $s = suggestion(['direction' => 'outbound']);

    $this->actingAs($this->owner)->post("/email-leads/{$s->id}/convert", ['as' => 'opportunity']);

    $opportunity = Opportunity::sole();
    expect($opportunity->lead->status->value)->toBe('qualified')
        ->and($opportunity->lead->converted_to_opportunity_at)->not->toBeNull()
        ->and($opportunity->contact_email)->toBe('mary@acme.co.ke')
        ->and(Email::sole()->only(['opportunity_id', 'from', 'to', 'direction']))
        ->toBe(['opportunity_id' => $opportunity->id, 'from' => 'me@mybiz.co.ke', 'to' => 'mary@acme.co.ke', 'direction' => 'outbound']);
    $this->get(route('web.opportunities.show', $opportunity))->assertOk()->assertInertia(fn ($p) => $p->has('opportunity.emails', 1));
});

test('dismissing forgets the email, and only admins may look', function () {
    $s = suggestion();
    $sales = User::factory()->create();
    $sales->assignRole(Role::findOrCreate('sales', 'web'));
    $this->actingAs($sales)->get('/email-leads')->assertForbidden();
    $this->post("/email-leads/{$s->id}/convert", ['as' => 'lead'])->assertForbidden();

    $this->actingAs($this->owner)->get('/email-leads')->assertOk()->assertInertia(fn ($p) => $p->component('email-leads/index', false)->has('suggestions.data', 1));
    $this->post("/email-leads/{$s->id}/dismiss")->assertRedirect();
    expect($s->fresh()->only(['status', 'body', 'summary']))->toBe(['status' => 'dismissed', 'body' => null, 'summary' => null]);

    $this->patch('/email-leads/settings', ['enabled' => true])->assertRedirect();
    Queue::assertPushed(ScanEmailLeadsJob::class);
});
