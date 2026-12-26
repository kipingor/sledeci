<?php

use App\Jobs\ScanEmailLeadsJob;
use App\Models\BusinessProfile;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailSuggestion;
use App\Models\Lead;
use App\Models\Mailbox;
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

function scanMail(): array
{
    return app(EmailLeadScout::class)->run(Mailbox::firstWhere('user_id', test()->owner->id));
}

function suggestion(array $values = []): EmailSuggestion
{
    return EmailSuggestion::create([
        'user_id' => test()->owner->id, 'zoho_message_id' => 'm1', 'status' => 'suggested', 'direction' => 'inbound', 'mailbox' => 'me@mybiz.co.ke',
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
        'business_name' => 'My Biz', 'services' => ['Booking software'],
        'onboarding_completed_at' => now(), 'completed_by' => $this->owner->id,
    ])->save();
    Mailbox::create(['user_id' => $this->owner->id, 'leads_enabled' => true]); // the mailbox in .env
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

    expect(scanMail())->toBe(['status' => 'ok', 'checked' => 3, 'suggested' => 2]);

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

    expect(scanMail())->toBe(['status' => 'ok', 'checked' => 0, 'suggested' => 0]);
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

    expect(scanMail())->toBe(['status' => 'ok', 'checked' => 5, 'suggested' => 0]);
    expect($ai->prompts)->toBe([])
        ->and(EmailSuggestion::where('status', 'ignored')->count())->toBe(5)
        ->and(EmailSuggestion::where('status', 'ignored')->whereNotNull('subject')->exists())->toBeFalse();
});

test('emails the AI could not judge are tried again', function () {
    mailbox([mailItem('in', 'mary@acme.co.ke', 'me@mybiz.co.ke')]);

    mailAi(screen: 'Sorry, I cannot help.');
    expect(scanMail()['status'])->toBe('incomplete')->and(EmailSuggestion::count())->toBe(0);
    mailAi(read: 'Hmm.');
    expect(scanMail()['status'])->toBe('incomplete')->and(EmailSuggestion::count())->toBe(0);
    mailAi(read: '{"is_lead": false}');
    expect(scanMail()['status'])->toBe('ok')->and(EmailSuggestion::sole()->status)->toBe('ignored');
});

test('it reads nothing while switched off, and says when the mailbox fails', function () {
    mailAi();
    Http::fake(['*' => Http::response('', 500)]);
    expect(scanMail())->toBe(['status' => 'mail_failed'])
        ->and(Mailbox::sole()->leads_last_run['status'])->toBe('mail_failed');

    Mailbox::sole()->update(['leads_enabled' => false]);
    $sent = Http::recorded()->count();
    expect(scanMail())->toBe(['status' => 'off'])->and(Http::recorded()->count())->toBe($sent);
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

test('dismissing forgets the email', function () {
    $s = suggestion();

    $this->actingAs($this->owner)->get('/email-leads')->assertOk()->assertInertia(fn ($p) => $p->component('email-leads/index', false)->has('suggestions.data', 1));
    $this->post("/email-leads/{$s->id}/dismiss")->assertRedirect();
    expect($s->fresh()->only(['status', 'body', 'summary']))->toBe(['status' => 'dismissed', 'body' => null, 'summary' => null]);

    $this->patch('/email-leads/settings', ['enabled' => true])->assertRedirect();
    Queue::assertPushed(ScanEmailLeadsJob::class, fn ($job) => $job->mailbox->user_id === $this->owner->id);
});

test('nobody else sees the suggestions or the email, not even another admin', function (string $role) {
    $other = User::factory()->create();
    $other->assignRole(Role::findOrCreate($role, 'web'));
    $s = suggestion();

    $this->actingAs($other)->get('/email-leads')->assertOk()->assertInertia(fn ($p) => $p->has('suggestions.data', 0)->where('mailConnected', false));
    $this->post("/email-leads/{$s->id}/convert", ['as' => 'lead'])->assertNotFound();
    $this->post("/email-leads/{$s->id}/dismiss")->assertNotFound();
    $this->patch('/email-leads/settings', ['enabled' => true])->assertStatus(422);
    expect(app(DailyBriefingService::class)->mail($other))->toBeNull()
        ->and(collect(app(DailyBriefingService::class)->attention($other))->firstWhere('key', 'email_leads'))->toBeNull();

    $this->actingAs($this->owner)->post("/email-leads/{$s->id}/convert", ['as' => 'opportunity']);
    $email = Email::sole();
    $this->get("/emails/{$email->id}")->assertOk();

    // Give them a lead they may open; the email in it must still be missing.
    Lead::query()->update(['owner_id' => $other->id]);
    $this->actingAs($other)->get(route('web.leads.show', Lead::sole()))->assertOk()->assertInertia(fn ($p) => $p->where('lead.title', 'Booking software for Acme')->has('lead.emails', 0));
    $this->get(route('web.opportunities.show', Opportunity::sole()))->assertOk()->assertInertia(fn ($p) => $p->has('opportunity.emails', 0));
    $this->get('/emails')->assertOk()->assertInertia(fn ($p) => $p->has('emails.data', 0)->where('stats.received', 0));
    $this->get("/emails/{$email->id}")->assertNotFound();
})->with(['sales', 'super-admin']);

test('each user connects, checks and disconnects their own mailbox', function () {
    config(['services.zoho_mail.connect_client_id' => 'web-id', 'services.zoho_mail.connect_client_secret' => 'web-secret']);
    $sales = User::factory()->create();
    $sales->assignRole(Role::findOrCreate('sales', 'web'));
    mailAi();
    Http::fake([
        'accounts.zoho.com/oauth/v2/token/revoke' => Http::response(['status' => 'success']),
        'accounts.zoho.com/oauth/v2/token' => fn ($r) => Http::response(['access_token' => $r['client_id'].'-token'] + ($r['grant_type'] === 'authorization_code' ? ['refresh_token' => 'sales-refresh'] : [])),
        'mail.zoho.com/api/accounts' => Http::response(['data' => [['accountId' => '777', 'primaryEmailAddress' => 'Sales@mybiz.co.ke']]]),
        'mail.zoho.com/api/accounts/777/messages/view*' => Http::response(['data' => [mailItem('x', 'mary@acme.co.ke', 'sales@mybiz.co.ke')]]),
        'mail.zoho.com/api/accounts/777/folders/*' => Http::response(['data' => ['content' => 'Please quote']]),
    ]);

    $this->actingAs($sales)->get('/settings/email/callback?code=c&state=guess')->assertForbidden();
    $to = $this->post('/settings/email/connect')->assertRedirect()->headers->get('Location');
    parse_str(parse_url($to, PHP_URL_QUERY), $query);
    expect($to)->toStartWith('https://accounts.zoho.com/oauth/v2/auth?')->and($query['scope'])->toBe('ZohoMail.messages.READ,ZohoMail.messages.CREATE,ZohoMail.accounts.READ');
    $this->get('/settings/email/callback?code=c&state='.$query['state'])->assertRedirect('/settings/email')->assertSessionHas('success');

    $mailbox = Mailbox::firstWhere('user_id', $sales->id);
    expect($mailbox->address)->toBe('sales@mybiz.co.ke')
        ->and($mailbox->getRawOriginal('refresh_token'))->not->toContain('sales-refresh')
        ->and($mailbox->toArray())->not->toHaveKey('refresh_token');
    $this->get('/settings/email')->assertOk()->assertInertia(fn ($p) => $p->component('settings/email', false)->where('address', 'sales@mybiz.co.ke')->where('fromServer', false));

    $mailbox->update(['leads_enabled' => true]);
    expect(app(EmailLeadScout::class)->run($mailbox)['suggested'])->toBe(1)
        ->and(EmailSuggestion::sole()->user_id)->toBe($sales->id);
    Notification::assertSentTo($sales, EmailLeadNotification::class);
    Notification::assertNotSentTo($this->owner, EmailLeadNotification::class);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/777/messages/view') && $r->hasHeader('Authorization', 'Zoho-oauthtoken web-id-token'));

    $this->delete('/settings/email')->assertRedirect();
    expect(Mailbox::pluck('user_id')->all())->toBe([$this->owner->id])->and(EmailSuggestion::count())->toBe(0);
});

test('a refused connection changes nothing, and the mailbox in .env stays the owner\'s', function () {
    config(['services.zoho_mail.connect_client_id' => 'web-id', 'services.zoho_mail.connect_client_secret' => 'web-secret']);
    Mailbox::query()->delete();
    Http::fake([
        'accounts.zoho.com/*' => Http::response(['error' => 'invalid_code', 'access_token' => 'tok']),
        'mail.zoho.com/api/accounts' => Http::response(['data' => [['accountId' => '123', 'primaryEmailAddress' => 'me@mybiz.co.ke']]]),
    ]);

    $this->actingAs($this->owner)->withSession(['mailbox_state' => 's'])->get('/settings/email/callback?code=c&state=s')->assertSessionHas('error');
    expect(Mailbox::count())->toBe(0);
    $this->get('/settings/email')->assertInertia(fn ($p) => $p->where('connected', true)->where('fromServer', true)->where('address', 'me@mybiz.co.ke'));
    $this->delete('/settings/email')->assertNotFound();
    $this->patch('/email-leads/settings', ['enabled' => true])->assertRedirect();
    expect(Mailbox::sole()->only(['user_id', 'leads_enabled', 'refresh_token']))->toBe(['user_id' => $this->owner->id, 'leads_enabled' => true, 'refresh_token' => null]);
});
