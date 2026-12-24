<?php

use App\Models\User;
use Database\Factories\EmployeeFactory;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Sledeci\Accounting\Models\AccountingPeriod;
use Sledeci\Accounting\Models\ChartOfAccount;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\JournalEntry;
use Sledeci\Accounting\Models\Payment;
use Sledeci\Accounting\Services\PostingEngine;
use Sledeci\KenyaPayments\Services\MobileMoneyService;
use Sledeci\KenyaPayroll\Models\PayrollRun;
use Sledeci\KenyaPayroll\Services\PayrollRunService;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo('2026-12-24 10:00:00');
    Mail::fake();
    Queue::fake();
    Http::fake();
    $this->seed(ChartOfAccountsSeeder::class);
    $this->user = User::factory()->create(['phone' => null]);
    $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($this->user);
});

function ledgerInvoice(string $status = 'draft', array $overrides = []): Invoice
{
    return Invoice::factory()->create([
        'client_id' => test()->user->id, 'project_id' => null, 'currency' => 'KES', 'status' => $status,
        'issue_date' => '2026-12-10', 'due_date' => '2026-12-31', 'subtotal' => 1000, 'tax' => 0, 'total' => 1000,
        'lines' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => 1000, 'amount' => 1000]],
        ...$overrides,
    ]);
}

function invoiceForm(float $price, string $date = '2026-12-10'): array
{
    return [
        'client_id' => test()->user->id, 'issue_date' => $date, 'due_date' => '2026-12-31', 'currency' => 'KES',
        'lines' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => $price]],
    ];
}

function expenseForm(float $amount): array
{
    return ['description' => 'Fuel', 'amount' => $amount, 'date' => '2026-12-05', 'category' => 'fuel'];
}

function payInvoice(Invoice $invoice, float $amount)
{
    return test()->post("/invoices/{$invoice->id}/payment", ['amount' => $amount, 'channel' => 'bank', 'paid_at' => '2026-12-20']);
}

/** Account balances by code, zeroes left out; also checks that the books balance. */
function ledger(): array
{
    expect(JournalEntry::where('status', '!=', 'posted')->count())->toBe(0);
    foreach (JournalEntry::all() as $entry) {
        expect($entry->totalDebits())->toEqualWithDelta($entry->totalCredits(), 0.005);
    }

    return ChartOfAccount::all()->mapWithKeys(fn ($a) => [$a->code => round($a->balance(), 2)])
        ->filter()->sortKeys()->all();
}

test('sending a draft posts it, and creating or resending does not', function () {
    $this->post('/invoices', invoiceForm(1000));
    $invoice = Invoice::sole();
    expect(ledger())->toBe([]);

    $this->post("/invoices/{$invoice->id}/send", [])->assertSessionHas('success');
    $this->post("/invoices/{$invoice->id}/send", [])->assertSessionHas('success');

    expect(ledger())->toEqual(['1100' => 1000, '6100' => 1000])
        ->and(JournalEntry::count())->toBe(1);
});

test('VAT on the invoice goes to VAT payable, not revenue', function () {
    $invoice = ledgerInvoice('draft', ['tax' => 160, 'total' => 1160]);
    $invoice->update(['status' => 'issued']);

    expect(ledger())->toEqual(['1100' => 1160, '3400' => 160, '6100' => 1000]);
});

test('payments post by hand, by mobile money, and settle the receivable', function () {
    $invoice = ledgerInvoice();
    $invoice->update(['status' => 'issued']);

    payInvoice($invoice, 400)->assertSessionHas('success');
    foreach ([1, 2] as $delivery) {
        app(MobileMoneyService::class)->recordMobilePayment($invoice, [
            'channel' => 'mpesa', 'amount' => 600, 'mobile_money_code' => 'QWE1',
        ]);
    }

    expect(ledger())->toEqual(['1020' => 1000, '6100' => 1000])
        ->and($invoice->fresh()->status)->toBe('paid')
        ->and(JournalEntry::count())->toBe(3);
});

test('a draft paid in parts posts everything once it stops being a draft', function () {
    $invoice = ledgerInvoice();

    payInvoice($invoice, 400);
    expect(ledger())->toBe([]);

    payInvoice($invoice, 600);
    expect(ledger())->toEqual(['1020' => 1000, '6100' => 1000]);
});

test('editing an issued invoice replaces its entry; editing the notes does not', function () {
    $invoice = ledgerInvoice();
    $invoice->update(['status' => 'issued']);

    $this->put("/invoices/{$invoice->id}", ['notes' => 'Thanks', ...invoiceForm(1000)])->assertSessionHas('success');
    expect(JournalEntry::count())->toBe(1);

    $this->put("/invoices/{$invoice->id}", invoiceForm(1500))->assertSessionHas('success');

    expect(ledger())->toEqual(['1100' => 1500, '6100' => 1500])
        ->and(JournalEntry::count())->toBe(3)
        ->and($invoice->fresh()->posting_status)->toBe('posted');
});

test('cancelling takes the invoice out of the ledger today', function () {
    $invoice = ledgerInvoice();
    $invoice->update(['status' => 'issued']);

    $this->post("/invoices/{$invoice->id}/cancel")->assertSessionHas('success');
    $this->post("/invoices/{$invoice->id}/cancel");

    expect(ledger())->toBe([])
        ->and(JournalEntry::where('is_reversal', true)->sole()->entry_date->toDateString())->toBe('2026-12-24')
        ->and($invoice->fresh()->posting_status)->toBe('reversed');
});

test('expenses post, follow edits and leave when deleted', function () {
    $this->post('/expenses', expenseForm(500))->assertSessionHas('success');
    $expense = Expense::sole();
    expect(ledger())->toEqual(['3100' => 500, '8900' => 500])
        ->and($expense->posting_status)->toBe('posted');

    $this->put("/expenses/{$expense->id}", expenseForm(700))->assertSessionHas('success');
    expect(ledger())->toEqual(['3100' => 700, '8900' => 700]);

    $this->delete("/expenses/{$expense->id}")->assertSessionHas('success');
    expect(ledger())->toBe([])->and(Expense::count())->toBe(0);
});

test('a receipt saved without an amount posts when the scan fills it in', function () {
    $this->post('/expenses', expenseForm(0));
    expect(ledger())->toBe([]);

    $this->postJson('/expenses/'.Expense::sole()->id.'/ocr-apply', ['amount' => 250])->assertOk();

    expect(ledger())->toEqual(['3100' => 250, '8900' => 250]);
});

test('a posting failure never blocks new work, but does block a change that would leave the books wrong', function () {
    $this->post('/expenses', expenseForm(500));
    AccountingPeriod::where('period_number', 12)->update(['status' => 'locked']);

    $this->post('/expenses', expenseForm(90))->assertSessionHas('success');
    expect(Expense::latest('id')->first()->posting_status)->toBe('unposted');

    $first = Expense::oldest('id')->first();
    $this->put("/expenses/{$first->id}", expenseForm(700))->assertSessionHas('error');
    $this->delete("/expenses/{$first->id}")->assertSessionHas('error');

    expect((float) $first->fresh()->amount)->toBe(500.0)
        ->and(ledger())->toEqual(['3100' => 500, '8900' => 500]);
});

test('a correction to a closed month is dated today', function () {
    $invoice = ledgerInvoice('draft', ['issue_date' => '2026-11-10']);
    $invoice->update(['status' => 'issued']);
    AccountingPeriod::where('period_number', 11)->update(['status' => 'closed']);

    $this->put("/invoices/{$invoice->id}", invoiceForm(1500, '2026-11-10'))->assertSessionHas('success');

    expect(ledger())->toEqual(['1100' => 1500, '6100' => 1500])
        ->and(JournalEntry::whereDate('entry_date', '2026-12-24')->count())->toBe(2);
});

test('records from before automatic posting wait for Post Pending', function () {
    $old = ledgerInvoice('issued');
    ledgerInvoice('draft');
    ledgerInvoice('cancelled');
    $expense = Expense::factory()->create(['amount' => 50, 'currency' => 'KES', 'incurred_at' => '2026-12-01', 'project_id' => null]);

    // Work on an old invoice does not pull it, or its payment, into the ledger.
    $this->put("/invoices/{$old->id}", invoiceForm(1200));
    payInvoice($old, 1200);
    expect(ledger())->toBe([]);

    $this->get('/accounting/journal')->assertInertia(fn ($page) => $page
        ->where('pending', ['invoices' => 1, 'payments' => 1, 'expenses' => 1, 'payroll runs' => 0]));

    $this->post('/accounting/journal/post-pending')->assertSessionHas('success', '3 record(s) posted.');
    $this->post('/accounting/journal/post-pending')->assertSessionHas('success', '0 record(s) posted.');

    expect(ledger())->toEqual(['1020' => 1200, '3100' => 50, '6100' => 1200, '8900' => 50])
        ->and($expense->fresh()->posting_status)->toBe('posted');
});

test('the migration marks expenses the old button posted, so they are not posted again', function () {
    $expense = Expense::factory()->create(['amount' => 50, 'currency' => 'KES', 'incurred_at' => '2026-12-01', 'project_id' => null]);
    $entry = app(PostingEngine::class)->postExpense($expense);
    Expense::query()->update(['posting_status' => 'unposted', 'journal_entry_id' => null]);

    (require base_path('packages/accounting/database/migrations/2026_12_24_130050_link_posted_expenses_to_their_entries.php'))->up();
    $this->post('/accounting/journal/post-pending');

    expect(JournalEntry::count())->toBe(1)
        ->and($expense->fresh()->journal_entry_id)->toBe($entry->id);
});

test('payroll posts the cost on approval and the bank payment when paid', function () {
    EmployeeFactory::new()->create([
        'basic_salary' => 100_000, 'house_allowance' => 0, 'transport_allowance' => 0, 'other_allowances' => 0,
        'helb_deduction' => 1_500, 'active' => true,
    ]);
    $service = app(PayrollRunService::class);
    $run = $service->create(2026, 11);
    $service->compute($run);
    expect(ledger())->toBe([]);

    $this->post("/payroll/runs/{$run->id}/approve")->assertSessionHas('success');

    $run->refresh();
    $net = (float) $run->total_net;
    $owed = [
        '3220' => (float) $run->total_paye, '3230' => 2750.0, '3240' => 12000.0, '3250' => 3000.0, '3260' => 1500.0,
        '8100' => 100000.0, '8120' => 7500.0,
    ];
    expect(ledger())->toEqual(['3210' => $net] + $owed)
        ->and(JournalEntry::sole()->entry_date->toDateString())->toBe('2026-11-30');

    $this->post("/payroll/runs/{$run->id}/paid", ['payment_date' => '2026-12-01'])->assertSessionHas('success');

    expect(ledger())->toEqual(['1020' => -$net] + $owed)
        ->and(PayrollRun::awaitingLedger()->count())->toBe(0);
});

test('payroll approved before automatic posting waits for Post Pending', function () {
    $run = PayrollRun::create([
        'created_by' => $this->user->id, 'year' => 2026, 'month' => 10, 'reference' => 'PAYROLL-2026-10',
        'status' => 'approved', 'total_gross' => 1000, 'total_net' => 1000,
    ]);

    app(PayrollRunService::class)->markPaid($run, '2026-11-01');
    expect(ledger())->toBe([]);

    $this->post('/accounting/journal/post-pending')->assertSessionHas('success', '1 record(s) posted.');

    expect(ledger())->toEqual(['1020' => -1000, '8100' => 1000]);
});
