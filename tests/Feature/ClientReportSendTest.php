<?php

use App\Mail\WorkflowEmail;
use App\Models\AuditLog;
use App\Models\MessageLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Clients\Models\ClientReport;

beforeEach(function () {
    Mail::fake();
    $this->user = User::factory()->create();
    $this->user->assignRole('manager');
    $this->client = User::factory()->create(['email' => 'client@example.com', 'is_client' => true]);
    $this->report = ClientReport::create(['client_id' => $this->client->id, 'title' => 'December report', 'period_type' => 'monthly',
        'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'content' => 'First text', 'status' => 'draft']);
});

function sendReport(string $content)
{
    return test()->actingAs(test()->user)->post('/client-reports/'.test()->report->id.'/send', ['content' => $content]);
}

test('sending a report emails the edited text to the client once', function () {
    sendReport("# Hello\n\n**Progress:** good <script>x</script> [site](https://example.com)")->assertSessionHas('success');
    sendReport('Again')->assertSessionHas('error');

    Mail::assertQueuedCount(1);
    Mail::assertQueued(WorkflowEmail::class, function (WorkflowEmail $mail) {
        $html = $mail->render();

        return $mail->hasTo('client@example.com') && $mail->emailSubject === 'December report'
            && str_contains($html, '<strong>Progress:</strong>') && ! str_contains($html, '<script>');
    });
    expect($this->report->refresh())->status->toBe('sent')->sent_at->not->toBeNull()->content->toStartWith('# Hello')
        ->and(MessageLog::sole())->template->toBe('client_report')->to_email->toBe('client@example.com')
        ->and(AuditLog::where('event', 'client_report_sent')->count())->toBe(1);
});

test('a report with gaps or no address is kept as a draft', function () {
    sendReport('Mitigation: [Add mitigation steps here]')->assertSessionHas('error');
    expect($this->report->refresh())->status->toBe('draft')->content->toBe('Mitigation: [Add mitigation steps here]');

    $this->client->forceFill(['email' => ''])->save();
    sendReport('Ready')->assertSessionHas('error');

    Mail::assertNothingQueued();
    expect($this->report->refresh()->status)->toBe('draft');
});

test('read-only staff cannot send a report', function () {
    $this->user->syncRoles(['viewer']);
    sendReport('Ready')->assertForbidden();
    Mail::assertNothingQueued();
});

test('report amounts use the currency of the invoices', function () {
    $metrics = fn () => $this->actingAs($this->user)->getJson("/api/v1/client-report-metrics?client_id={$this->client->id}&type=general")->assertOk();

    Invoice::factory()->create(['client_id' => $this->client->id, 'currency' => 'UGX', 'status' => 'issued', 'total' => 100]);
    $metrics()->assertJson(['currency' => 'UGX', 'billed' => 100]);

    Invoice::factory()->create(['client_id' => $this->client->id, 'currency' => 'USD', 'status' => 'issued', 'total' => 100]);
    $metrics()->assertJson(['currency' => null]);
});
