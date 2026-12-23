<?php

use App\Jobs\ResearchProspectJob;
use App\Models\BusinessProfile;
use App\Models\Contact;
use App\Models\Prospect;
use App\Models\ProspectEmail;
use App\Models\User;
use App\Notifications\OutreachAgentNotification;
use App\Services\AI\AiClientInterface;
use App\Services\Outreach\OsmCompanySource;
use App\Services\Outreach\OutreachException;
use App\Services\Outreach\OutreachSender;
use App\Services\Outreach\ProspectScout;
use App\Services\Outreach\WebsiteReader;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Sleep;
use Spatie\Permission\Models\Role;

const NAIROBI = ['tags' => ['name' => 'Nairobi'], 'bounds' => ['minlat' => -1.44, 'minlon' => 36.66, 'maxlat' => -1.16, 'maxlon' => 37.1]];

/** No real DNS in tests; hosts resolve to a public address unless listed. */
class FakeDnsReader extends WebsiteReader
{
    public static array $hosts = [];

    protected function resolve(string $host): array
    {
        return self::$hosts[$host] ?? ['93.184.216.34'];
    }
}

class FakeDnsScout extends ProspectScout
{
    protected function acceptsMail(string $email): bool
    {
        return ! str_contains($email, 'dead');
    }
}

function outreachAi(int $score = 85): void
{
    $ai = Mockery::mock(AiClientInterface::class);
    $ai->shouldReceive('chat')->andReturnUsing(fn ($prompt) => match (true) {
        str_contains($prompt, 'OpenStreetMap tags') => '{"tags": ["tourism=hotel", "evil=x", "shop=a\"];out;"]}',
        str_contains($prompt, 'You screen companies') => 'Sure: {"score": '.$score.', "reasons": ["Runs three hotels"], "signals": ["Opening in Naivasha"], "contact_name": "Mary Wanjiru", "contact_role": "General Manager"}',
        default => '{"emails": [{"subject": "Bookings at Acme", "body": "Hello Mary,\nFirst"}, {"subject": "One idea", "body": "Second"}, {"subject": "Last note", "body": "Third"}]}',
    });
    app()->instance(AiClientInterface::class, $ai);
}

function fakeWeb(array $more = []): void
{
    Http::fake($more + [
        'maps.vk.com/*' => fn ($r) => Http::response(['elements' => str_contains($r['data'], 'out tags bb') ? [NAIROBI] : [
            ['tags' => ['name' => 'Acme Hotel', 'website' => 'https://www.acme.co.ke/']],
            ['tags' => ['name' => 'Acme Hotel Annex', 'contact:website' => 'acme.co.ke']],
            ['tags' => ['name' => 'Page only', 'website' => 'https://facebook.com/pageonly']],
        ]]),
        'www.acme.co.ke/contact' => Http::response('Write to <a href="mailto:mary.wanjiru@acme.co.ke">Mary Wanjiru</a> or info@acme.co.ke. Site by hello@webagency.example', 200, ['Content-Type' => 'text/html']),
        'www.acme.co.ke/*' => Http::response('<h1>Acme Hotel</h1><a href="/contact">Contact us</a><script>secret()</script>', 200, ['Content-Type' => 'text/html']),
        'accounts.zoho.com/*' => Http::response(['access_token' => 'tok']),
        'mail.zoho.com/api/accounts' => Http::response(['data' => [['accountId' => '123', 'primaryEmailAddress' => 'me@mybiz.co.ke']]]),
        'mail.zoho.com/api/accounts/123/messages/search*' => Http::response(['data' => []]),
        'mail.zoho.com/api/accounts/123/messages' => Http::response(['status' => ['code' => 200]]),
    ]);
}

function sentCount(): int
{
    return Http::recorded(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/123/messages'))->count();
}

function readyProspect(array $values = []): Prospect
{
    $prospect = Prospect::create([
        'owner_id' => test()->owner->id, 'company' => 'Acme Hotel', 'website' => 'https://www.acme.co.ke/', 'domain' => 'acme.co.ke',
        'source' => 'osm', 'status' => 'ready', 'fit_score' => 85, 'email' => 'info@acme.co.ke', 'email_source' => 'website', ...$values,
    ]);
    foreach ([1, 2, 3] as $step) {
        $prospect->emails()->create(['step' => $step, 'subject' => "Subject {$step}", 'body' => "Body {$step}"]);
    }

    return $prospect;
}

beforeEach(function () {
    Notification::fake();
    Queue::fake();
    Cache::flush();
    Sleep::fake();
    FakeDnsReader::$hosts = [];
    app()->bind(WebsiteReader::class, FakeDnsReader::class);
    app()->bind(ProspectScout::class, FakeDnsScout::class);

    $this->owner = User::factory()->create();
    $this->owner->assignRole(Role::findOrCreate('super-admin', 'web'));
    BusinessProfile::current()->forceFill([
        'business_name' => 'My Biz', 'description' => 'Booking software', 'services' => ['Booking software'], 'ideal_client' => 'Hotels',
        'target_regions' => ['Nairobi'], 'tone_of_voice' => 'Friendly', 'email_signature' => 'Antony, My Biz', 'outreach_enabled' => true,
        'onboarding_completed_at' => now(), 'completed_by' => $this->owner->id,
    ])->save();
    config(['services.zoho_mail' => [
        'client_id' => 'id', 'client_secret' => 'secret', 'refresh_token' => 'refresh', 'account_id' => '123',
        'accounts_url' => 'https://accounts.zoho.com', 'api_url' => 'https://mail.zoho.com',
    ]]);
});

test('the daily run finds a company, drafts three emails and sends none', function () {
    outreachAi();
    fakeWeb();

    expect(app(ProspectScout::class)->run())->toBe(['status' => 'ok', 'checked' => 1, 'ready' => 1]);

    $prospect = Prospect::sole();
    expect($prospect->status)->toBe('ready')
        ->and($prospect->email)->toBe('info@acme.co.ke')
        ->and($prospect->contact_name)->toBe('Mary Wanjiru')
        ->and($prospect->emails)->toHaveCount(3)
        ->and($prospect->emails->pluck('status')->unique()->all())->toBe(['draft'])
        ->and(sentCount())->toBe(0);
    Notification::assertSentTo($this->owner, OutreachAgentNotification::class, fn ($n) => $n->kind === 'digest' && $n->toArray($this->owner)['type'] === 'outreach_agent_digest');
    // Only plain map tags reach the search query.
    Http::assertSent(fn ($r) => str_contains($r->url(), 'overpass') && str_contains($r['data'], '"tourism"="hotel"]["name"]["website"](-1.44,36.66,-1.16,37.1)') && ! str_contains($r['data'], 'evil') && ! str_contains($r['data'], 'shop'));

    // The next run does not research the same company again.
    expect(app(ProspectScout::class)->run()['checked'])->toBe(0);
});

test('poor fits, unreadable sites and blocked companies are dismissed', function () {
    outreachAi(score: 20);
    fakeWeb();
    app(ProspectScout::class)->run();
    expect(Prospect::sole()->status)->toBe('dismissed')->and(ProspectEmail::count())->toBe(0);

    Prospect::query()->delete();
    BusinessProfile::current()->update(['do_not_contact' => ['@Acme.co.ke']]);
    outreachAi();
    app(ProspectScout::class)->run();
    expect(Prospect::sole()->fit_reasons)->toBe(['On your do-not-contact list.']);
});

test('a broken company search is reported, not taken for an empty one', function (mixed $answer) {
    outreachAi();
    fakeWeb(['maps.vk.com/*' => Http::response($answer)]);

    expect(app(ProspectScout::class)->run())->toBe(['status' => 'source_failed']);
    Notification::assertSentTo($this->owner, OutreachAgentNotification::class, fn ($n) => $n->kind === 'failed');
})->with([
    'html error page' => ['<html>runtime error: open64</html>'],
    'timed out query' => [['elements' => [], 'remark' => 'runtime error: Query timed out']],
]);

test('a busy map server is tried again and its last good list is kept', function () {
    outreachAi();
    $answers = [Http::response('busy', 504), Http::response(['elements' => [NAIROBI]]), Http::response(['elements' => [['tags' => ['name' => 'Acme Hotel', 'website' => 'https://www.acme.co.ke/']]]])];
    fakeWeb(['maps.vk.com/*' => function () use (&$answers) {
        return array_shift($answers) ?? Http::response('busy', 504);
    }]);
    $searches = fn () => Http::recorded(fn ($r) => str_contains($r->url(), 'maps.vk.com'))->count();
    $search = fn () => app(OsmCompanySource::class)->companies(BusinessProfile::current());

    expect($search())->toHaveCount(1)->and($searches())->toBe(3);
    Sleep::assertSleptTimes(1);

    // Fresh list: the server is left alone. Old list: it is asked again, and kept when that fails.
    $search();
    expect($searches())->toBe(3);
    $this->travel(20)->days();
    expect($search())->toHaveCount(1)->and($searches())->toBe(19);
});

test('the agent does not run while switched off', function () {
    Http::fake();
    BusinessProfile::current()->update(['outreach_enabled' => false]);
    expect(app(ProspectScout::class)->run())->toBe(['status' => 'not_ready']);
    Http::assertNothingSent();
});

test('websites that lead to private addresses are never fetched', function () {
    FakeDnsReader::$hosts = ['inside.example' => ['10.0.0.5'], 'meta.example' => ['169.254.169.254']];
    Http::fake([
        'redirects.example/*' => Http::response('', 302, ['Location' => 'http://meta.example/latest']),
        '*' => Http::response('secret'),
    ]);
    $reader = app(WebsiteReader::class);

    expect($reader->read('http://inside.example/'))->toBeNull()
        ->and($reader->read('http://redirects.example/'))->toBeNull()
        ->and($reader->read('http://public.example:8080/'))->toBeNull()
        ->and($reader->read('file:///etc/passwd'))->toBeNull();
    Http::assertSentCount(1); // only the redirecting page itself
});

test('only the company\'s own published addresses are picked up, shared ones first', function () {
    fakeWeb();
    $site = app(WebsiteReader::class)->read('https://www.acme.co.ke/');
    expect($site['emails'])->toBe(['info@acme.co.ke', 'mary.wanjiru@acme.co.ke'])
        ->and($site['text'])->not->toContain('secret()');
});

test('pressing Send sends one email with the signature and opt-out link', function () {
    fakeWeb();
    $prospect = readyProspect();

    $this->actingAs($this->owner)->post(route('web.prospects.emails.send', $prospect->emails[0]))->assertSessionHas('success');

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/123/messages')
        && $r['fromAddress'] === 'me@mybiz.co.ke' && $r['toAddress'] === 'info@acme.co.ke' && $r['mailFormat'] === 'plaintext'
        && str_contains($r['content'], 'Body 1') && str_contains($r['content'], 'Antony, My Biz') && str_contains($r['content'], '/opt-out/'.$prospect->id));
    $prospect->refresh();
    expect($prospect->status)->toBe('contacted')
        ->and($prospect->emails[0]->status)->toBe('sent')
        ->and($prospect->emails[1]->due_at->isSameDay(now()->addDays(4)))->toBeTrue();

    // Pressing again, or sending the follow-up early, does nothing.
    $this->post(route('web.prospects.emails.send', $prospect->emails[0]))->assertSessionHas('error');
    $this->post(route('web.prospects.emails.send', $prospect->emails[1]))->assertSessionHas('error', 'This follow-up is not due yet.');
    expect(sentCount())->toBe(1);
});

test('the daily limit holds', function () {
    fakeWeb();
    BusinessProfile::current()->update(['outreach_daily_sends' => 1]);
    $a = readyProspect();
    $b = readyProspect(['company' => 'Other', 'domain' => 'other.co.ke', 'email' => 'info@other.co.ke']);
    $sender = app(OutreachSender::class);

    $sender->send($a->emails[0]);
    expect(fn () => $sender->send($b->emails[0]))->toThrow(OutreachException::class, 'limit');
    expect(sentCount())->toBe(1);
});

test('a refused email stays a draft and an unclear answer waits for a person', function () {
    $answers = [fn () => Http::response(['status' => ['code' => 404]], 404), fn () => throw new ConnectionException('timeout')];
    fakeWeb(['mail.zoho.com/api/accounts/123/messages' => function () use (&$answers) {
        return array_shift($answers)();
    }]);
    $prospect = readyProspect();
    $email = $prospect->emails[0];
    $sender = app(OutreachSender::class);

    expect(fn () => $sender->send($email))->toThrow(OutreachException::class, 'refused');
    expect($email->refresh()->status)->toBe('draft');

    expect(fn () => $sender->send($email))->toThrow(OutreachException::class, 'may or may not');
    expect($email->refresh()->status)->toBe('unconfirmed');
    expect(fn () => $sender->send($email))->toThrow(OutreachException::class);

    $this->actingAs($this->owner)->post(route('web.prospects.emails.confirm', $email), ['sent' => true])->assertRedirect();
    expect($email->refresh()->status)->toBe('sent')->and($prospect->refresh()->status)->toBe('contacted');
});

test('a reply stops the follow-ups', function () {
    fakeWeb(['mail.zoho.com/api/accounts/123/messages/search*' => fn () => Http::response(['data' => [
        ['fromAddress' => 'mary.wanjiru@acme.co.ke', 'summary' => 'Yes, call me. > reply STOP or opt out here', 'receivedtime' => (string) now()->getTimestampMs()],
    ]])]);
    $prospect = readyProspect();
    app(OutreachSender::class)->send($prospect->emails[0]);
    $this->travel(5)->days();

    $followUp = $prospect->emails()->where('step', 2)->first();
    expect(fn () => app(OutreachSender::class)->send($followUp))->toThrow(OutreachException::class, 'replied');
    expect($prospect->refresh()->status)->toBe('replied')->and(sentCount())->toBe(1);
});

test('the inbox check records opt-outs and bounces', function () {
    fakeWeb(['mail.zoho.com/api/accounts/123/messages/view*' => fn () => Http::response(['data' => [
        ['fromAddress' => 'info@acme.co.ke', 'summary' => 'STOP', 'receivedTime' => (string) now()->addMinute()->getTimestampMs()],
        ['fromAddress' => 'mailer-daemon@zoho.com', 'summary' => 'Could not deliver to info@other.co.ke', 'receivedTime' => (string) now()->addMinute()->getTimestampMs()],
    ]])]);
    $acme = readyProspect();
    $other = readyProspect(['company' => 'Other', 'domain' => 'other.co.ke', 'email' => 'info@other.co.ke']);
    $quiet = readyProspect(['company' => 'Quiet', 'domain' => 'quiet.co.ke', 'email' => 'info@quiet.co.ke']);
    foreach ([$acme, $other, $quiet] as $p) {
        app(OutreachSender::class)->send($p->emails[0]);
    }

    app(OutreachSender::class)->checkInbox();

    expect($acme->refresh()->status)->toBe('opted_out')
        ->and($other->refresh()->status)->toBe('bounced')
        ->and($quiet->refresh()->status)->toBe('contacted')
        // The whole company is blocked, not just that address.
        ->and(Prospect::blockedReason('New name', 'new.example', 'sales@acme.co.ke'))->not->toBeNull();
});

test('the opt-out link needs a valid signature and a button press', function () {
    $prospect = readyProspect();
    $this->get("/opt-out/{$prospect->id}")->assertForbidden();

    $this->get(URL::signedRoute('outreach.opt-out', ['prospect' => $prospect->id]))->assertOk()->assertSee('Stop emails to Acme Hotel');
    expect($prospect->refresh()->status)->toBe('ready');

    $this->post(URL::signedRoute('outreach.opt-out.store', ['prospect' => $prospect->id]))->assertOk();
    expect($prospect->refresh()->status)->toBe('opted_out');
});

test('existing contacts are not cold emailed', function () {
    fakeWeb();
    $prospect = readyProspect();
    Contact::create(['owner_id' => $this->owner->id, 'name' => 'Mary', 'email' => 'mary@acme.co.ke']);
    expect(fn () => app(OutreachSender::class)->send($prospect->emails[0]))->toThrow(OutreachException::class, 'Already in your contacts');
    expect(sentCount())->toBe(0);
});

test('admins can add a company, edit a draft and turn a prospect into a lead', function () {
    $this->actingAs($this->owner);
    $this->post(route('web.prospects.store'), ['company' => 'New Co', 'website' => 'new.co.ke'])->assertSessionHasNoErrors();
    Queue::assertPushed(ResearchProspectJob::class);
    $this->post(route('web.prospects.store'), ['company' => 'New Co', 'website' => 'https://www.new.co.ke/home'])->assertSessionHasErrors('website');

    $prospect = readyProspect();
    $this->patch(route('web.prospects.emails.update', $prospect->emails[0]), ['subject' => 'Mine', 'body' => 'My words'])->assertSessionHasNoErrors();
    expect($prospect->emails()->first()->body)->toBe('My words');

    $this->get(route('web.prospects.index'))->assertOk();
    $this->post(route('web.prospects.convert', $prospect))->assertRedirect();
    expect($prospect->refresh()->status)->toBe('converted')->and($prospect->lead_id)->not->toBeNull();
});

test('other roles cannot open prospects or send', function () {
    $prospect = readyProspect();
    $sales = User::factory()->create();
    $sales->assignRole(Role::findOrCreate('sales', 'web'));

    $this->actingAs($sales)->get(route('web.prospects.index'))->assertForbidden();
    $this->post(route('web.prospects.emails.send', $prospect->emails[0]))->assertForbidden();
    $this->get(route('settings.outreach-agent'))->assertForbidden();
});

test('admins can save the settings and send a test email', function () {
    fakeWeb();
    $this->actingAs($this->owner)->get(route('settings.outreach-agent'))->assertOk();
    $this->patch(route('settings.outreach-agent.update'), [
        'outreach_enabled' => true, 'ideal_client' => 'Clinics', 'target_regions' => [' Kiambu ', ''],
        'outreach_daily_prospects' => 5, 'outreach_daily_sends' => 8,
    ])->assertSessionHasNoErrors();
    expect(BusinessProfile::current()->target_regions)->toBe(['Kiambu'])->and(BusinessProfile::current()->outreach_daily_sends)->toBe(8);

    $this->post(route('settings.outreach-agent.test'))->assertSessionHas('success');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/123/messages') && $r['toAddress'] === $this->owner->email);
});

test('a website is only accepted when it is the company\'s own', function (string $website, ?string $domain) {
    expect(OsmCompanySource::company('X', $website)['domain'] ?? null)->toBe($domain);
})->with([
    ['www.Acme.co.ke/home', 'acme.co.ke'],
    ['https://m.facebook.com/acme', null],
    ['http://localhost/', null],
    ['not a site', null],
]);
