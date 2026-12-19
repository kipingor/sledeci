<?php

use App\Enums\LeadStatus;
use App\Mail\WorkflowEmail;
use App\Models\AutomationRule;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

function automationRule(string $actionType, array $config): AutomationRule
{
    return AutomationRule::create([
        'name' => 'Test rule',
        'trigger_type' => 'lead_status_changed',
        'trigger_conditions' => ['status' => 'won'],
        'action_type' => $actionType,
        'action_config' => $config,
        'is_active' => true,
    ]);
}

beforeEach(function () {
    $this->owner = User::factory()->create(['email' => 'owner@example.com']);
    $this->lead = Lead::factory()->create([
        'title' => 'Acme fit-out',
        'status' => LeadStatus::WON,
        'owner_id' => $this->owner->id,
        'created_by' => $this->owner->id,
    ]);
});

it('sends the email with variables filled in', function () {
    Mail::fake();
    $rule = automationRule('send_email', [
        'to' => 'client@example.com',
        'subject' => 'Welcome, {lead.title}',
        'body' => 'Status: {lead.status}',
    ]);

    $log = $rule->execute($this->lead);

    Mail::assertSent(WorkflowEmail::class, fn (WorkflowEmail $mail) => $mail->hasTo('client@example.com')
        && $mail->emailSubject === 'Welcome, Acme fit-out'
        && $mail->body === 'Status: won'
        && $mail->lead->is($this->lead));
    expect($log->status)->toBe('success')
        ->and($log->result['to'])->toBe('client@example.com');
});

it('emails the opportunity contact when no recipient is configured', function () {
    Mail::fake();
    $opportunity = Opportunity::factory()->create(['lead_id' => $this->lead->id, 'contact_email' => 'buyer@example.com']);

    automationRule('send_email', ['subject' => 'Hi', 'body' => 'Thanks'])->execute($opportunity);

    Mail::assertSent(WorkflowEmail::class, fn (WorkflowEmail $mail) => $mail->hasTo('buyer@example.com'));
});

it('fails the log and sends nothing when the recipient is invalid', function () {
    Mail::fake();
    $rule = automationRule('send_email', ['to' => 'not-an-email', 'subject' => 'Hi', 'body' => 'x']);

    expect(fn () => $rule->execute($this->lead))->toThrow(InvalidArgumentException::class);

    Mail::assertNothingSent();
    expect($rule->logs()->first()->status)->toBe('failed');
});

it('creates a task in the configured project', function () {
    $project = Project::factory()->create();
    $rule = automationRule('create_task', [
        'project_id' => $project->id,
        'title' => 'Kick-off call for {lead.title}',
        'priority' => 'critical',
        'due_in_days' => 3,
    ]);

    $log = $rule->execute($this->lead);

    $task = Task::findOrFail($log->result['task_id']);
    expect($task->title)->toBe('Kick-off call for Acme fit-out')
        ->and($task->project_id)->toBe($project->id)
        ->and($task->assigned_to)->toBe($this->owner->id)
        ->and($task->priority)->toBe('high')
        ->and($task->due_date->toDateString())->toBe(now()->addDays(3)->toDateString())
        ->and($rule->fresh()->execution_count)->toBe(1);
});

it('fails create_task without a project', function () {
    $rule = automationRule('create_task', ['title' => 'Orphan']);

    expect(fn () => $rule->execute($this->lead))->toThrow(InvalidArgumentException::class);
    expect(Task::count())->toBe(0);
});

it('dry-runs a rule through the test endpoint without acting', function () {
    Mail::fake();
    $manager = User::factory()->create();
    $manager->assignRole('manager');
    $rule = automationRule('send_email', ['to' => 'client@example.com', 'subject' => 'Hi {lead.title}', 'body' => 'x']);

    $this->actingAs($manager)
        ->postJson("/api/v1/automation-rules/{$rule->id}/test", [
            'triggerable_type' => 'lead',
            'triggerable_id' => $this->lead->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.conditions_match', true)
        ->assertJsonPath('data.preview.to', 'client@example.com')
        ->assertJsonPath('data.preview.subject', 'Hi Acme fit-out');

    Mail::assertNothingSent();
    expect($rule->logs()->count())->toBe(0);
});

it('reports a misconfigured rule from the test endpoint', function () {
    $manager = User::factory()->create();
    $manager->assignRole('manager');
    $rule = automationRule('create_task', ['title' => 'No project']);

    $this->actingAs($manager)
        ->postJson("/api/v1/automation-rules/{$rule->id}/test", [
            'triggerable_type' => 'lead',
            'triggerable_id' => $this->lead->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});
