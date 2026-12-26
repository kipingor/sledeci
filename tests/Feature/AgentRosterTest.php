<?php

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\Project;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\InvoiceChaser;
use App\Services\ProjectUpdates;
use App\Services\QuietCustomers;
use Sledeci\Accounting\Models\Invoice;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->late = Invoice::factory()->create(['client_id' => User::factory()->create()->id, 'status' => 'issued', 'total' => 1000, 'due_date' => today()->subDays(3)]);
});

function switchAgent(string $agent, bool $on)
{
    return test()->actingAs(test()->admin)->patch("/agents/{$agent}", ['on' => $on]);
}

function roster(): array
{
    return collect(test()->actingAs(test()->admin)->get('/agents')->assertOk()->viewData('page')['props']['agents'])->keyBy('key')->all();
}

test('the page shows each agent, what waits and what it did this week', function () {
    ActivityService::log('reminder_sent', $this->late);
    AuditLog::where('event', 'reminder_sent')->sole()->replicate()->forceFill(['created_at' => now()->subDays(8)])->save();

    expect(roster())->toHaveCount(9)
        ->and(roster()['invoice_chaser'])->on->toBeTrue()->waiting->toBe(1)->did->toBe(['1 sent by your team']);
});

test('an agent that is switched off drafts and sends nothing until it is switched on', function () {
    switchAgent('quiet_customers', false);
    switchAgent('invoice_chaser', false)->assertSessionHas('success');

    expect(app(InvoiceChaser::class)->waiting())->toBeEmpty()
        ->and(roster()['invoice_chaser']['on'])->toBeFalse()
        ->and(AuditLog::where('event', 'agent_switched')->latest('id')->first()->new_values)->toEqual(['agent' => 'invoice_chaser', 'on' => false]);
    $this->post("/invoices/{$this->late->id}/reminders/send", ['text' => 'Pay', 'owed' => 1000])->assertSessionHas('error');

    switchAgent('invoice_chaser', true);
    expect(app(InvoiceChaser::class)->waiting())->toHaveCount(1)
        ->and(BusinessProfile::current()->agents_off)->toBe(['quiet_customers']);
});

test('every switch reaches its agent', function () {
    foreach (['brief' => 'morning_brief_enabled', 'tenders' => 'tenders_enabled', 'outreach' => 'outreach_enabled', 'marketing' => 'marketing_enabled', 'proposals' => 'proposals_enabled'] as $agent => $column) {
        switchAgent($agent, true);
        expect(BusinessProfile::current()->{$column})->toBeTrue();
        switchAgent($agent, false);
        expect(BusinessProfile::current()->{$column})->toBeFalse();
    }
    switchAgent('nobody', false)->assertNotFound();

    $client = User::factory()->create();
    Invoice::factory()->create(['client_id' => $client->id, 'status' => 'paid', 'issue_date' => today()->subDays(150)]);
    expect(app(QuietCustomers::class)->waiting())->toHaveCount(1);
    switchAgent('quiet_customers', false);
    expect(app(QuietCustomers::class)->waiting())->toBeEmpty();

    Project::create(['name' => 'Solar', 'status' => 'active', 'owner_id' => $this->admin->id, 'client_id' => $client->id])
        ->forceFill(['created_at' => now()->subDays(9)])->save();
    expect(app(ProjectUpdates::class)->waiting($this->admin))->toHaveCount(1);
    switchAgent('project_updates', false);
    expect(app(ProjectUpdates::class)->waiting($this->admin))->toBeEmpty();
});

test('only administrators can see or switch agents', function () {
    $manager = User::factory()->create();
    $manager->assignRole('manager');

    $this->actingAs($manager)->get('/agents')->assertForbidden();
    $this->patch('/agents/invoice_chaser', ['on' => false])->assertForbidden();
});
