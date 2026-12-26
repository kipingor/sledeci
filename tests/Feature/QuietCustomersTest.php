<?php

use App\Mail\WorkflowEmail;
use App\Models\AuditLog;
use App\Models\MessageLog;
use App\Models\Project;
use App\Models\User;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\QuietCustomers;
use Illuminate\Support\Facades\Mail;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Clients\Models\ClientFollowUp;

beforeEach(function () {
    Mail::fake();
    config(['services.whatsapp.token' => null, 'services.africas_talking.api_key' => null]);
    $this->user = User::factory()->create();
    $this->user->assignRole('sales');
});

/** A customer with a paid invoice this many days ago, for each number given. */
function customer(array $daysAgo, string $name = 'Acme Builders'): User
{
    $client = User::factory()->create(['name' => $name, 'is_client' => true]);
    foreach ($daysAgo as $days) {
        Invoice::factory()->create(['client_id' => $client->id, 'project_id' => null, 'status' => 'paid', 'issue_date' => today()->subDays($days), 'lines' => [['description' => 'Printer toner']]]);
    }

    return $client;
}

function quietNames(): array
{
    return array_column(app(QuietCustomers::class)->waiting()->all(), 'name');
}

test('a customer is quiet after twice their usual gap', function (array $daysAgo, bool $quiet) {
    customer($daysAgo);

    expect(quietNames())->toBe($quiet ? ['Acme Builders'] : []);
})->with([
    'monthly buyer, two months silent' => [[121, 91, 61], true],
    'monthly buyer, not yet two months' => [[120, 90, 60], false],
    'yearly buyer, eight months silent' => [[970, 605, 240], false],
    'daily buyer gets at least a month' => [[23, 22, 21], false],
    'bought once, four months silent' => [[121], true],
    'bought once, three months silent' => [[90], false],
    'gone for over two years' => [[900, 870, 840], false],
]);

test('a customer someone is already dealing with is left out', function (Closure $busy) {
    $client = customer([200, 170, 140]);
    expect(quietNames())->toHaveCount(1);
    $busy($client);

    expect(quietNames())->toBe([]);
})->with([
    'unpaid invoice' => fn (User $c) => Invoice::factory()->create(['client_id' => $c->id, 'status' => 'overdue', 'issue_date' => today()->subDays(140)]),
    'running project' => fn (User $c) => Project::create(['name' => 'Rewiring', 'client_id' => $c->id, 'owner_id' => test()->user->id, 'status' => 'active']),
    'planned follow-up' => fn (User $c) => ClientFollowUp::create(['client_id' => $c->id, 'subject' => 'Call', 'scheduled_at' => now()->addWeek()]),
]);

test('sending emails the edited text once and then leaves the customer alone for three months', function () {
    $client = customer([200, 170, 140]);
    $send = fn () => $this->actingAs($this->user)->post("/clients/{$client->id}/check-in", ['text' => 'Habari, how is the shop?']);
    $send()->assertSessionHas('success');
    $send()->assertSessionHas('error');

    Mail::assertQueuedCount(1);
    Mail::assertQueued(WorkflowEmail::class, fn ($mail) => $mail->hasTo($client->email) && $mail->body === "Hi Acme Builders,\n\nHabari, how is the shop?");
    expect(MessageLog::sole())->sent_by->toBe($this->user->id)->template->toBe('check_in')
        ->and(AuditLog::where('event', 'checkin_sent')->sole()->user_id)->toBe($this->user->id);

    $this->travel(89)->days();
    expect(quietNames())->toBe([]);
    $this->travel(2)->days();
    expect(quietNames())->toHaveCount(1);
});

test('not now rests three months, never lasts until it is undone', function () {
    $client = customer([200, 170, 140]);
    $choose = fn (string $choice) => $this->actingAs($this->user)->post("/clients/{$client->id}/check-in/decide", ['choice' => $choice])->assertSessionHas('success');

    $choose('skipped');
    expect(quietNames())->toBe([]);
    $this->travel(91)->days();
    expect(quietNames())->toHaveCount(1);

    $choose('stopped');
    $this->travel(200)->days();
    expect(quietNames())->toBe([])->and(app(QuietCustomers::class)->stopped()->pluck('id')->all())->toBe([$client->id]);
    $choose('allowed');
    expect(quietNames())->toHaveCount(1);
});

test('the page and the brief follow access to clients', function () {
    $client = customer([200, 170, 140]);
    $this->actingAs($this->user)->get('/clients/quiet')->assertInertia(fn ($page) => $page->component('clients/quiet')
        ->where('customers.0.usual_gap', 30)->where('customers.0.last_item', 'Printer toner')->where('canSend', true));
    $count = fn (User $user) => collect(app(DailyBriefingService::class)->attention($user))->firstWhere('key', 'quiet_customers')['count'] ?? 0;
    $hr = User::factory()->create();
    $hr->assignRole('human resource');
    expect($count($this->user))->toBe(1)->and($count($hr))->toBe(0);

    $this->actingAs($hr)->get('/clients/quiet')->assertForbidden();
    $this->post("/clients/{$client->id}/check-in", ['text' => 'x'])->assertForbidden();
});
