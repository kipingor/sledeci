<?php

use App\Models\AuditLog;
use App\Models\MessageLog;
use App\Models\User;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\InvoiceChaser;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Sledeci\Accounting\Mail\InvoiceMail;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\Payment;

beforeEach(function () {
    Mail::fake();
    config(['services.whatsapp.token' => null, 'services.africas_talking.api_key' => null]);
    $this->user = User::factory()->create();
    $this->user->assignRole('accountant');
    $this->client = User::factory()->create(['name' => 'Acme Builders', 'email' => 'pay@acme.example']);
});

function lateInvoice(int $days, array $over = []): Invoice
{
    return Invoice::factory()->create($over + ['client_id' => test()->client->id, 'status' => 'issued', 'currency' => 'KES', 'total' => 1000, 'due_date' => today()->subDays($days)]);
}

function reminders(): array
{
    return app(InvoiceChaser::class)->waiting()->all();
}

function sendDraft(Invoice $invoice, array $over = [])
{
    return test()->actingAs(test()->user)->from('/invoices/reminders')
        ->post("/invoices/{$invoice->id}/reminders/send", $over + ['text' => 'Please pay us.', 'owed' => 1000]);
}

test('only unpaid late invoices get a draft, for what is still owed', function () {
    lateInvoice(0);
    lateInvoice(5, ['status' => 'paid']);
    lateInvoice(5, ['status' => 'draft']);
    $settled = lateInvoice(5);
    Payment::factory()->create(['invoice_id' => $settled->id, 'amount' => 1000]);
    $part = lateInvoice(5);
    Payment::factory()->create(['invoice_id' => $part->id, 'amount' => 400]);

    expect(array_column(reminders(), 'id'))->toBe([$part->id])
        ->and(reminders()[0]['text'])->toContain('600.00 KES')->toContain($part->number);
});

test('the wording gets firmer as the invoice gets later', function (int $days, string $tone) {
    lateInvoice($days);

    expect(reminders()[0]['tone'])->toBe($tone);
})->with([[1, 'Friendly'], [7, 'Friendly'], [8, 'Asks for a date'], [22, 'Firm'], [44, 'Firm'], [45, 'Final'], [200, 'Final']]);

test('a sent or skipped reminder comes back only at the next step', function (string $action) {
    $invoice = lateInvoice(2);
    $action === 'send' ? sendDraft($invoice) : $this->actingAs($this->user)->post("/invoices/{$invoice->id}/reminders/skip");
    expect(reminders())->toBe([])
        ->and(AuditLog::where('auditable_id', $invoice->id)->where('event', $action === 'send' ? 'reminder_sent' : 'reminder_skipped')->sole()->user_id)->toBe($this->user->id);

    $this->travel(5)->days();
    expect(reminders())->toBe([]);
    $this->travel(1)->days();
    expect(reminders()[0]['tone'])->toBe('Asks for a date');
})->with(['send', 'skip']);

test('two reminders are never closer together than three days', function () {
    $invoice = lateInvoice(7);
    sendDraft($invoice);

    $this->travel(1)->days();
    expect(reminders())->toBe([]);
    $this->travel(3)->days();
    expect(reminders())->toHaveCount(1);
});

test('sending emails the edited text once, and a second click does nothing', function () {
    $invoice = lateInvoice(3);
    sendDraft($invoice, ['text' => 'Habari, please pay us.'])->assertSessionHas('success');
    sendDraft($invoice)->assertSessionHas('error');

    Mail::assertQueuedCount(1);
    Mail::assertQueued(InvoiceMail::class, fn ($mail) => $mail->hasTo('pay@acme.example')
        && $mail->message === 'Habari, please pay us.' && str_starts_with($mail->envelope()->subject, "Reminder: invoice {$invoice->number}"));
    expect(MessageLog::sole()->sent_by)->toBe($this->user->id);
});

test('nothing is sent when a payment came in after the draft was opened', function () {
    $invoice = lateInvoice(3);
    Payment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 400]);

    sendDraft($invoice)->assertSessionHas('error');
    Mail::assertNothingOutgoing();
});

test('a text message keeps the edited words and is signed by the company', function () {
    config(['services.whatsapp.token' => 'token', 'services.whatsapp.phone_number_id' => '1']);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'x']]])]);
    $this->client->forceFill(['phone' => '+254700000001'])->save();
    sendDraft(lateInvoice(3))->assertSessionHas('success');

    expect(MessageLog::sole())->body->toStartWith('Hi Acme Builders, Please pay us.')->sent_by->toBe($this->user->id);
});

test('read-only and sales staff cannot send or skip', function (string $role, int $page) {
    $invoice = lateInvoice(3);
    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs($user)->get('/invoices/reminders')->assertStatus($page);
    $this->post("/invoices/{$invoice->id}/reminders/send", ['text' => 'x', 'owed' => 1000])->assertForbidden();
    $this->post("/invoices/{$invoice->id}/reminders/skip")->assertForbidden();
    Mail::assertNothingOutgoing();
})->with([['auditor', 200], ['sales', 403]]);

test('the brief counts reminders that can be sent, and not clients without contact details', function () {
    $count = fn () => collect(app(DailyBriefingService::class)->attention($this->user))->firstWhere('key', 'invoice_reminders')['count'] ?? 0;
    lateInvoice(3, ['client_id' => null, 'buyer_name' => 'Walk-in']);
    expect($count())->toBe(0);

    lateInvoice(3);
    expect($count())->toBe(1);
});

test('a reminder email shows what is still owed after a part payment', function () {
    $invoice = lateInvoice(3);
    Payment::factory()->create(['invoice_id' => $invoice->id, 'amount' => 400]);

    $html = (new InvoiceMail($invoice, 'Hello', reminder: true))->render();
    expect($html)->toContain('Paid so far')->toContain('KES 600.00');
});
