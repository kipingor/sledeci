<?php

use App\Mail\WorkflowEmail;
use App\Models\MessageLog;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\ProjectUpdates;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['services.whatsapp.token' => null, 'services.africas_talking.api_key' => null]);
    $this->user = User::factory()->create();
    $this->user->assignRole('project manager');
    $this->travel(-10)->days();
    $this->project = Project::create(['name' => 'Clinic solar', 'status' => 'active', 'owner_id' => $this->user->id,
        'client_id' => User::factory()->create(['name' => 'Baraka Clinic'])->id]);
    $this->travelBack();
});

function task(string $title, array $over = []): Task
{
    return Task::create($over + ['project_id' => test()->project->id, 'title' => $title, 'status' => 'todo', 'priority' => 'medium']);
}

function updates(?User $user = null): array
{
    return app(ProjectUpdates::class)->waiting($user ?? test()->user)->all();
}

function sendUpdate(?User $user = null)
{
    return test()->actingAs($user ?? test()->user)->post('/projects/'.test()->project->id.'/updates/send', ['text' => updates($user)[0]['text'] ?? 'Hello']);
}

test('the draft says what was finished, what is running and what comes next, and warns the sender about late work', function () {
    task('Mount panels', ['status' => 'done', 'completed_at' => today()->subDays(2)]);
    task('Order cables', ['status' => 'done', 'completed_at' => today()->subDays(40)]);
    task('Wire inverter', ['status' => 'in_progress', 'endAt' => today()->subDay()]);
    task('Train staff', ['endAt' => today()->addDays(5)]);
    task('Yearly service', ['endAt' => today()->addDays(200)]);
    Milestone::create(['project_id' => $this->project->id, 'title' => 'Roof ready', 'completed_at' => today()->subDays(3), 'status' => 'achieved']);

    expect(updates()[0])->late_tasks->toBe(1)
        ->text->toBe("Here is this week's update on Clinic solar.\n\nFinished:\n- Roof ready\n- Mount panels\n\nIn progress:\n- Wire inverter\n\nNext:\n- Train staff\n\nIf you have any questions, just reply to this message.");
});

test('nothing is made up when no work was recorded', function () {
    expect(updates()[0]['text'])->toBe('');
    $this->actingAs($this->user)->post("/projects/{$this->project->id}/updates/send", ['text' => ''])->assertSessionHasErrors('text');
    Mail::assertNothingOutgoing();
});

test('an update goes out once a week and does not repeat finished work', function () {
    task('Mount panels', ['status' => 'done', 'completed_at' => today()]);
    sendUpdate()->assertSessionHas('success');
    sendUpdate()->assertSessionHas('error');
    Mail::assertQueuedCount(1);
    Mail::assertQueued(WorkflowEmail::class, fn ($mail) => $mail->emailSubject === 'Update on Clinic solar' && str_contains($mail->body, '- Mount panels'));
    expect(MessageLog::sole())->messageable_type->toBe(Project::class)->sent_by->toBe($this->user->id);

    // Finished later the same day, after the update went out.
    task('Test battery', ['status' => 'done', 'completed_at' => today()]);
    $this->travel(6)->days();
    expect(updates())->toBe([]);
    $this->travel(1)->days();
    expect(updates()[0]['text'])->toContain('Test battery')->not->toContain('Mount panels');
});

test('skipping waits a week and keeps the finished work for the next draft', function () {
    task('Mount panels', ['status' => 'done', 'completed_at' => today()]);
    $this->actingAs($this->user)->post("/projects/{$this->project->id}/updates/skip")->assertSessionHas('success');
    expect(updates())->toBe([]);
    $this->travel(7)->days();
    expect(updates()[0]['text'])->toContain('Mount panels');
});

test('only the project owner and admins see or send an update', function () {
    $other = User::factory()->create();
    $other->assignRole('project manager');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    task('Mount panels', ['status' => 'in_progress']);

    expect(updates($other))->toBe([])->and(updates($admin))->toHaveCount(1);
    sendUpdate($other)->assertForbidden();
    $this->post("/projects/{$this->project->id}/updates/skip")->assertForbidden();
    $this->get('/projects/updates')->assertOk();
    Mail::assertNothingOutgoing();
});

test('paused projects, new projects and projects without a client get no draft', function (array $change) {
    $this->project->forceFill($change)->save();

    expect(updates())->toBe([]);
})->with([[['status' => 'on_hold']], [['client_id' => null]], [fn () => ['created_at' => now()->subDays(3)]]]);
