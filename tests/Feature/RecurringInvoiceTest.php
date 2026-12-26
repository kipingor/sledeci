<?php

use App\Models\AuditLog;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\InvoiceChaser;
use App\Services\RecurringInvoiceService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Sledeci\Accounting\Mail\InvoiceMail;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\RecurringInvoice;

beforeEach(function () {
    Mail::fake();
    config(['services.whatsapp.token' => null, 'services.africas_talking.api_key' => null]);
    $this->travelTo('2027-01-10 08:00');
    $this->user = User::factory()->create();
    $this->user->assignRole('accountant');
    $this->client = User::factory()->create(['name' => 'Acme Builders', 'email' => 'pay@acme.example']);
});

function addRecurring(array $over = [])
{
    return test()->actingAs(test()->user)->post('/invoices/recurring', $over + [
        'client_id' => test()->client->id, 'name' => 'acme.co.ke domain and hosting', 'months' => 12, 'starts_on' => '2027-01-10', 'first_due' => '2027-01-24',
        'currency' => 'KES', 'lines' => [['description' => 'Domain', 'unit_price' => 1500], ['description' => 'Hosting', 'unit_price' => 8500]],
    ]);
}

function renewDue(): int
{
    return app(RecurringInvoiceService::class)->renewDue();
}

function draftReminder(): ?array
{
    return app(InvoiceChaser::class)->waiting()->first();
}

function sendReminder(array $draft)
{
    return test()->actingAs(test()->user)->post("/invoices/{$draft['id']}/reminders/send", ['text' => $draft['text'], 'owed' => $draft['owed']]);
}

test('a new one makes an invoice for the year from registration day', function () {
    addRecurring()->assertRedirect(route('web.invoices.show', Invoice::sole()));

    expect(Invoice::sole())->status->toBe('draft')->total->toEqual(10000)->expires_on->toBeNull()
        ->notes->toBe('acme.co.ke domain and hosting, 10 January 2027 to 9 January 2028.')
        ->and(RecurringInvoice::sole()->renews_on->toDateString())->toBe('2028-01-10');
});

test('the renewal invoice is made once, a month before the expiry date', function () {
    addRecurring(['first_due' => null]);
    $this->travelTo('2027-12-10');
    expect(renewDue())->toBe(0);
    $this->travelTo('2027-12-11');
    expect(renewDue())->toBe(1)->and(renewDue())->toBe(0);

    expect(Invoice::sole())->status->toBe('draft')->notes->toContain('10 January 2028 to 9 January 2029')
        ->and(Invoice::sole()->due_date->toDateString())->toBe('2028-01-10')
        ->and(RecurringInvoice::sole()->renews_on->toDateString())->toBe('2029-01-10');
});

test('reminders come a month, two weeks and three days before, then a red notice and two follow-ups', function () {
    addRecurring(['first_due' => null]);
    $seen = [];
    for ($day = today()->parse('2027-12-01'); $day->lt('2028-03-01'); $day = $day->addDay()) {
        $this->travelTo($day->addHours(8));
        renewDue();
        if ($draft = draftReminder()) {
            $seen[$day->toDateString()] = [$draft['tone'], $draft['renewal']['expired'], $draft['next_on']];
            sendReminder($draft)->assertSessionHas('success');
        }
    }

    expect($seen)->toBe([
        '2027-12-11' => ['One month before', false, '2027-12-25'],
        '2027-12-25' => ['Two weeks before', false, '2028-01-07'],
        '2028-01-07' => ['Last days', false, '2028-01-10'],
        '2028-01-10' => ['Expired', true, '2028-01-17'],
        '2028-01-17' => ['Expired, follow-up', true, '2028-01-24'],
        '2028-01-24' => ['Expired, last follow-up', true, null],
    ]);
});

test('sending the first reminder issues the invoice, and paying it ends the reminders', function () {
    addRecurring(['first_due' => null, 'starts_on' => '2026-01-20']);
    $draft = draftReminder();
    expect($draft['renewal']['issues'])->toBeTrue()->and($draft['text'])->toContain('expires in 10 days, on 20 January 2027')->toContain('10,000.00 KES');
    sendReminder($draft);

    $invoice = Invoice::sole();
    expect($invoice->status)->toBe('issued')->and($invoice->sent_at)->not->toBeNull();
    Mail::assertQueued(InvoiceMail::class, fn ($mail) => str_starts_with($mail->envelope()->subject, 'Renewal: acme.co.ke domain and hosting'));

    $invoice->payments()->create(['amount' => 10000, 'currency' => 'KES', 'method' => 'cash', 'paid_at' => now()]);
    $this->travelTo('2027-01-21');
    expect(draftReminder())->toBeNull();
});

test('a reminder that cannot be delivered leaves the renewal invoice a draft', function () {
    $this->client->forceFill(['phone' => '+254700000001'])->save();
    config(['services.africas_talking.api_key' => 'key']);
    Http::fake(['*' => Http::response([], 500)]);
    addRecurring(['first_due' => null, 'starts_on' => '2026-01-20']);
    sendReminder(draftReminder())->assertSessionHas('error');

    expect(Invoice::sole()->status)->toBe('draft');
});

test('the red notice shows in the email only once the service has expired', function () {
    addRecurring(['first_due' => null, 'starts_on' => '2026-01-20']);
    $mail = fn () => new InvoiceMail(Invoice::sole(), 'Hello', reminder: true);
    expect($mail()->render())->not->toContain('expired on');

    $this->travelTo('2027-01-22');
    expect($mail()->render())->toContain('expired on 20 January 2027')
        ->and($mail()->envelope()->subject)->toStartWith('Expired: acme.co.ke');
});

test('a price change reaches the unsent renewal invoice but not a sent one', function () {
    addRecurring(['first_due' => null, 'starts_on' => '2026-01-20']);
    $change = fn (int $price) => $this->put('/invoices/recurring/'.RecurringInvoice::sole()->id, ['name' => 'acme.co.ke', 'currency' => 'KES', 'lines' => [['description' => 'Domain', 'unit_price' => $price]]]);
    $change(12000)->assertSessionHasNoErrors();
    expect(Invoice::sole())->total->toEqual(12000)->notes->toBe('acme.co.ke, 20 January 2027 to 19 January 2028.');

    sendReminder(draftReminder());
    $change(15000);
    expect(Invoice::sole()->total)->toEqual(12000);
});

test('stopping deletes an unsent renewal invoice and ends reminders for a sent one', function (bool $sent) {
    addRecurring(['first_due' => null, 'starts_on' => '2026-01-20']);
    if ($sent) {
        sendReminder(draftReminder());
    }
    $this->post('/invoices/recurring/'.RecurringInvoice::sole()->id.'/stop')->assertSessionHas('success');

    $this->travelTo('2028-01-20');
    expect(renewDue())->toBe(0)->and(draftReminder())->toBeNull()->and(Invoice::count())->toBe($sent ? 1 : 0)
        ->and(AuditLog::where('event', 'ended')->sole()->user_id)->toBe($this->user->id);
})->with([true, false]);

test('monthly renewals keep to the 31st and are drafted two weeks before', function () {
    addRecurring(['first_due' => null, 'starts_on' => '2026-12-31', 'months' => 1]);
    $this->travelTo('2027-01-17');
    expect(renewDue())->toBe(1)->and(RecurringInvoice::sole()->renews_on->toDateString())->toBe('2027-02-28');
    $this->travelTo('2027-02-14');
    renewDue();
    expect(RecurringInvoice::sole()->renews_on->toDateString())->toBe('2027-03-31');
});

test('VAT is only added when the company is registered', function () {
    CompanySetting::current()->update(['vat_registered' => true]);
    addRecurring(['tax_rate' => 16]);

    expect(Invoice::sole())->tax->toEqual(1600)->total->toEqual(11600);
});

test('the page lists expiry dates, and only billing staff can change anything', function () {
    addRecurring(['first_due' => null, 'starts_on' => '2026-01-20']);
    $this->travelTo('2027-01-25');
    $this->get('/invoices/recurring')->assertInertia(fn ($page) => $page->component('invoices/recurring')
        ->where('recurring.0.expires_on', '2027-01-20')->where('recurring.0.days_left', -5)->where('recurring.0.invoice.sent', false)->where('canManage', true));

    $auditor = User::factory()->create();
    $auditor->assignRole('auditor');
    $this->actingAs($auditor)->get('/invoices/recurring')->assertOk()->assertInertia(fn ($page) => $page->where('canManage', false));
    $this->post('/invoices/recurring/'.RecurringInvoice::sole()->id.'/stop')->assertForbidden();
    $sales = User::factory()->create();
    $sales->assignRole('sales');
    $this->actingAs($sales)->get('/invoices/recurring')->assertForbidden();
});
