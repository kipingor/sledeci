<?php

use App\Models\BusinessProfile;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Mailbox;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\AI\AiClientInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['services.zoho_mail.connect_client_id' => 'web-id', 'services.zoho_mail.connect_client_secret' => 'web-secret']);
    BusinessProfile::current()->forceFill(['business_name' => 'Ota Dev', 'onboarding_completed_at' => now()])->save();
    $this->user = User::factory()->create(['name' => 'Antony K']);
    $this->user->assignRole(Role::findOrCreate('sales', 'web'));
    Mailbox::create(['user_id' => $this->user->id, 'address' => 'me@ota.test', 'zoho_account_id' => '777', 'refresh_token' => 'r']);
    $this->actingAs($this->user);
});

function contactAi(string|Throwable $answer): void
{
    $ai = Mockery::mock(AiClientInterface::class);
    $answer instanceof Throwable
        ? $ai->shouldReceive('chat')->andThrow($answer)
        : $ai->shouldReceive('chat')->andReturnUsing(function ($prompt) use ($answer) {
            test()->prompt = $prompt;

            return $answer;
        });
    app()->instance(AiClientInterface::class, $ai);
}

function zohoAnswers(mixed $send): void
{
    Http::fake([
        'accounts.zoho.com/*' => Http::response(['access_token' => 'tok']),
        'mail.zoho.com/api/accounts' => Http::response(['data' => [['accountId' => '777', 'primaryEmailAddress' => 'me@ota.test']]]),
        'mail.zoho.com/api/accounts/777/messages' => $send,
    ]);
}

function metJane(array $values = []): Contact
{
    return Contact::create($values + ['owner_id' => test()->user->id, 'name' => 'Jane Smith', 'email' => 'jane@acme.test', 'source' => 'other', 'status' => 'new']);
}

function handedToZoho(): int
{
    return Http::recorded(fn ($r) => str_ends_with($r->url(), '/777/messages'))->count();
}

test('a person is saved with only a name, before any AI is asked', function () {
    contactAi(new RuntimeException('must not be called'));

    $this->post('/contacts', ['name' => 'Jane Smith', 'source' => 'other'])->assertSessionHasNoErrors()->assertRedirect(route('web.contacts.show', Contact::sole()));

    expect(Contact::sole()->ai_email_draft)->toBeNull();
});

test('the draft uses the note but never the private notes, and sends nothing', function () {
    Http::fake();
    contactAi('{"subject": "Your website", "body": "Hi Jane,\nGood to meet you.", "summary": "Needs a site", "key_topics": ["website"], "follow_ups": [{"subject": "One", "body": "First"}, {"subject": "Two", "body": "Second"}, {"subject": "Three", "body": "Third"}]}');
    $contact = metJane(['event_name' => 'Tech Week', 'talking_points' => 'might want a website', 'notes' => 'slow payer']);

    $this->post("/contacts/{$contact->id}/regenerate-email")->assertRedirect();
    $this->post("/contacts/{$contact->id}/regenerate-email", ['tone' => 'formal'])->assertRedirect();

    expect($contact->refresh())
        ->ai_email_subject->toBe('Your website')
        ->ai_email_draft->toBe("Hi Jane,\nGood to meet you.\n\nBest regards,\nAntony K\nOta Dev")
        ->status->toBe('new')
        ->followUps->toHaveCount(3)
        ->and($this->prompt)->toContain('Tech Week', 'might want a website')->not->toContain('slow payer');
    Http::assertNothingSent();
});

test('without a usable AI answer there is still an email to approve', function (string|Throwable $answer) {
    contactAi($answer);
    $contact = metJane(['event_name' => 'Tech Week', 'talking_points' => 'seemed rude']);

    $this->post("/contacts/{$contact->id}/regenerate-email")->assertRedirect()->assertSessionHas('error');

    expect($contact->refresh()->ai_email_draft)->toContain('Hi Jane,', 'at Tech Week', 'Antony K')->not->toContain('rude');
})->with(['no key' => 'AI features are not available.', 'timeout' => new ConnectionException('timed out')]);

test('approving sends exactly what was on screen, once, from the user\'s own mailbox', function () {
    zohoAnswers(Http::response(['status' => ['code' => 200]]));
    $contact = metJane();
    $approved = ['subject' => 'Hello', 'body' => 'My edited words'];

    $this->post("/contacts/{$contact->id}/send-email", $approved)->assertSessionHasNoErrors();
    $this->post("/contacts/{$contact->id}/send-email", $approved)->assertSessionHasErrors('send');

    expect(handedToZoho())->toBe(1)->and($contact->refresh())
        ->status->toBe('email_sent')->ai_email_draft->toBe('My edited words')->email_sent_at->not->toBeNull()->follow_up_count->toBe(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && $r['fromAddress'] === 'me@ota.test'
        && $r['toAddress'] === 'jane@acme.test' && $r['subject'] === 'Hello' && $r['content'] === 'My edited words');
});

test('an email that did not surely go out is not marked as sent, and the edits are kept', function (Closure $answer, string $says) {
    zohoAnswers($answer());
    $contact = metJane();

    $this->post("/contacts/{$contact->id}/send-email", ['subject' => 'Hello', 'body' => 'My edited words'])->assertSessionHasErrors('send');

    expect(session('errors')->first('send'))->toContain($says)
        ->and($contact->refresh())->email_sent_at->toBeNull()->status->toBe('new')->ai_email_draft->toBe('My edited words');
})->with([
    'refused' => [fn () => Http::response([], 403), 'nothing was sent'],
    'server error' => [fn () => Http::response([], 500), 'may or may not'],
    'no answer' => [fn () => fn () => throw new ConnectionException('timeout'), 'may or may not'],
]);

test('only the owner can send, and only follow-ups of that contact', function () {
    zohoAnswers(Http::response(['status' => ['code' => 200]]));
    $mine = metJane();
    $other = metJane(['email' => 'bob@acme.test']);
    $followUp = $other->followUps()->create(['sequence' => 1, 'subject' => 'S', 'body' => 'B', 'scheduled_at' => now()]);
    $email = ['subject' => 'Hello', 'body' => 'Hi'];

    $this->post("/contacts/{$mine->id}/send-email/{$followUp->id}", $email)->assertNotFound();
    $this->post("/contacts/{$mine->id}/follow-ups/{$followUp->id}/send")->assertNotFound();
    $this->post("/contacts/{$other->id}/send-email/{$followUp->id}", $email)->assertSessionHasNoErrors();
    expect($followUp->refresh())->status->toBe('sent')->body->toBe('Hi');

    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($admin)->post("/contacts/{$mine->id}/send-email", $email)->assertForbidden();
    expect(handedToZoho())->toBe(1);
});

test('a contact becomes a lead and then an opportunity, once each', function () {
    $contact = metJane(['phone' => '0700000000', 'talking_points' => 'wants a website']);

    $this->post("/contacts/{$contact->id}/convert-to-lead")->assertRedirect(route('web.leads.show', Lead::sole()));
    $this->post("/contacts/{$contact->id}/convert-to-lead", ['as' => 'opportunity'])->assertRedirect(route('web.opportunities.show', Opportunity::sole()));
    $this->post("/contacts/{$contact->id}/convert-to-lead", ['as' => 'opportunity']);

    expect(Lead::sole()->opportunity->id)->toBe(Opportunity::sole()->id)
        ->and(Opportunity::sole())->contact_phone->toBe('0700000000')->contact_email->toBe('jane@acme.test')
        ->and($contact->refresh())->status->toBe('converted')->lead_id->toBe(Lead::sole()->id);
    $this->get("/contacts/{$contact->id}")->assertOk()->assertInertia(fn ($p) => $p->has('contact.lead.opportunity.id')->where('mailConnected', true));
});
