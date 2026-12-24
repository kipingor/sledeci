<?php

use App\Models\CompanySetting;
use App\Models\PosSale;
use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Sledeci\Accounting\Models\ExchangeRate;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\JournalEntry;
use Sledeci\Accounting\Services\PostingEngine;
use Sledeci\KenyaPayroll\Models\Employee;
use Sledeci\KenyaPayroll\Models\PayrollRun;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo('2027-02-10 10:00:00');
    Mail::fake();
    Queue::fake();
    $this->seed(ChartOfAccountsSeeder::class);
    $this->user = User::factory()->create(['phone' => null]);
    $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($this->user);
    CompanySetting::current()->update(['vat_registered' => true, 'default_vat_rate' => 16]);
});

function taxInvoice(float $net, float $vat, array $overrides = []): Invoice
{
    return Invoice::factory()->create([
        'client_id' => test()->user->id, 'project_id' => null, 'currency' => 'KES', 'status' => 'issued',
        'issue_date' => '2027-01-31', 'subtotal' => $net, 'tax' => $vat, 'total' => $net + $vat, ...$overrides,
    ]);
}

function taxExpense(float $amount, float $vat, string $date = '2027-01-05'): Expense
{
    return Expense::factory()->create(['amount' => $amount, 'vat' => $vat, 'currency' => 'KES', 'incurred_at' => $date, 'project_id' => null]);
}

function counterSale(string $utc, float $net, float $vat, string $status = 'completed'): void
{
    static $n = 0;
    $sale = new PosSale([
        'receipt_number' => 'T-'.++$n, 'cashier_id' => test()->user->id, 'subtotal' => $net + 10, 'discount' => 10,
        'tax' => $vat, 'total' => $net + $vat, 'currency' => 'KES', 'status' => $status,
    ]);
    $sale->created_at = $utc;
    $sale->save();
}

/** @return array{lines: array<string, array>, notes: string, all: array} */
function worksheet(string $path, array $query = []): array
{
    $data = null;
    test()->get("/accounting/reports/{$path}?".http_build_query($query))->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$data) {
            $data = $page->toArray()['props']['data'];
        });

    return ['lines' => array_column($data['lines'], null, 'label'), 'notes' => implode(' ', $data['notes']), 'all' => $data];
}

test('the VAT worksheet adds up the month and leaves out drafts, cancelled invoices and other months', function () {
    taxInvoice(1000, 160, ['buyer_kra_pin' => 'P051234567X']);
    taxInvoice(500, 0);
    taxInvoice(9000, 1440, ['status' => 'draft']);
    taxInvoice(9000, 1440, ['status' => 'cancelled']);
    taxInvoice(9000, 1440, ['issue_date' => '2027-02-01']);
    taxExpense(232, 32);
    taxExpense(100, 0);
    taxExpense(232, 32, '2027-02-01');

    // No period given: last month, which is the one due next.
    $sheet = worksheet('vat-return', ['other_input' => 20, 'blocked_input' => 12, 'credit_forward' => 5, 'withheld' => 15]);

    expect($sheet['lines']['Sales at 16%'])->toMatchArray(['value' => 1000, 'amount' => 160])
        ->and($sheet['lines']['Sales with no VAT']['value'])->toEqual(500)
        ->and($sheet['lines']['Expenses with VAT'])->toMatchArray(['value' => 200, 'amount' => 32])
        ->and($sheet['lines']['VAT you can claim']['amount'])->toEqual(40)
        ->and($sheet['lines']['VAT for the month']['amount'])->toEqual(120)
        ->and($sheet['lines']['VAT to pay']['amount'])->toEqual(100)
        ->and($sheet['all']['lists'][0]['rows'][0]['pin'])->toBe('P051234567X')
        ->and($sheet['all']['dates'][0]['date'])->toBe('2027-02-20')
        ->and($sheet['notes'])->toContain('zero-rated or exempt', '1 cancelled invoices');
});

test('more VAT paid than charged is a credit to carry forward', function () {
    taxExpense(232, 32);

    expect(worksheet('vat-return')['lines']['Credit to carry forward']['amount'])->toEqual(32);
});

test('counter sales count by the Kenyan calendar, after discount, without voided ones', function () {
    counterSale('2026-12-31 21:30:00', 100, 16);  // 00:30 on 1 January in Nairobi
    counterSale('2027-01-31 21:30:00', 700, 112); // already February in Nairobi
    counterSale('2027-01-10 09:00:00', 700, 112, 'voided');

    $sheet = worksheet('vat-return', ['period' => '2027-01']);
    expect($sheet['lines']['Sales at 16%'])->toMatchArray(['value' => 100, 'amount' => 16]);
});

test('foreign invoices are converted, or reported when there is no exchange rate', function () {
    taxInvoice(10, 1.6, ['currency' => 'USD']);
    expect(worksheet('vat-return')['notes'])->toContain('no exchange rate');

    ExchangeRate::create(['from_currency' => 'USD', 'to_currency' => 'KES', 'rate' => 130, 'rate_type' => 'spot', 'rate_date' => '2027-01-01', 'source' => 'manual']);
    $sheet = worksheet('vat-return');
    expect($sheet['lines']['Sales at 16%'])->toMatchArray(['value' => 1300, 'amount' => 208])
        ->and($sheet['notes'])->not->toContain('no exchange rate');
});

test('a company that is not VAT registered is told so, and unusual rates are flagged', function () {
    CompanySetting::current()->update(['vat_registered' => false]);
    taxInvoice(1000, 80);

    expect(worksheet('vat-return')['notes'])->toContain('not marked as VAT registered', 'ask your accountant', 'other than 16%');
});

test('claimable VAT on an expense goes to VAT receivable, not to costs', function () {
    $this->post('/expenses', ['description' => 'Paper', 'vendor' => 'Shop', 'amount' => 116, 'vat' => 16, 'date' => '2027-01-05'])->assertSessionHasNoErrors();

    $expense = Expense::sole();
    $lines = JournalEntry::findOrFail($expense->journal_entry_id)->lines()->with('account')->get()
        ->mapWithKeys(fn ($l) => ["{$l->account->code} {$l->type}" => (float) $l->amount])->all();
    expect($expense->vendor)->toBe('Shop')
        ->and($lines)->toEqual(['8900 debit' => 100.0, '1020 credit' => 116.0, '1400 debit' => 16.0]);

    // Correcting only the VAT corrects the ledger too.
    $this->put("/expenses/{$expense->id}", ['description' => 'Paper', 'amount' => 116, 'vat' => 0, 'date' => '2027-01-05'])->assertSessionHasNoErrors();
    expect($expense->fresh()->journalEntry->lines()->count())->toBe(2);

    $this->post('/expenses', ['description' => 'Typo', 'amount' => 16, 'vat' => 116, 'date' => '2027-01-05'])->assertSessionHasErrors('vat');
});

test('an unregistered company can not claim VAT on expenses', function () {
    CompanySetting::current()->update(['vat_registered' => false]);
    $this->post('/expenses', ['description' => 'Paper', 'amount' => 116, 'vat' => 16, 'date' => '2027-01-05']);

    expect((float) Expense::sole()->vat)->toBe(0.0);
});

test('the income tax worksheet goes from book profit to tax due', function () {
    foreach ([['1020', '6100', 1000], ['8900', '3100', 300], ['8600', '2190', 100], ['9300', '3420', 50]] as $i => [$debit, $credit, $amount]) {
        app(PostingEngine::class)->postLines('test', $i + 1, [
            ['account' => $debit, 'debit' => $amount], ['account' => $credit, 'credit' => $amount],
        ], ['date' => '2026-12-31']);
    }
    counterSale('2026-06-01 09:00:00', 700, 112);

    $sheet = worksheet('income-tax-return', [
        'disallowed' => 50, 'capital_allowances' => 150, 'losses' => 100, 'instalments' => 60, 'withheld' => 30,
    ]);

    // Profit before tax 600, whatever was booked as income tax.
    expect($sheet['lines']['Profit before tax in the books']['amount'])->toEqual(600)
        ->and($sheet['lines']['Add depreciation and amortisation']['amount'])->toEqual(100)
        ->and($sheet['lines']['Profit for tax']['amount'])->toEqual(600)
        ->and($sheet['lines']['Taxable income']['amount'])->toEqual(500)
        ->and($sheet['lines']['Tax at 30%']['amount'])->toEqual(150)
        ->and($sheet['lines']['Tax to pay']['amount'])->toEqual(60)
        ->and(array_column($sheet['all']['dates'], 'date'))->toBe(['2027-04-30', '2027-06-30'])
        ->and($sheet['notes'])->toContain('KES 700.00');

    // Closing the year empties the accounts but not the return.
    $this->post('/accounting/periods/close-year', ['ends_on' => '2026-12-31'])->assertSessionHasNoErrors();
    expect(worksheet('income-tax-return')['lines']['Profit before tax in the books']['amount'])->toEqual(600);
});

test('a loss means no tax, and tax already paid is overpaid', function () {
    taxExpense(500, 0, '2026-03-01');
    $expense = Expense::sole();
    app(PostingEngine::class)->postExpense($expense);

    $sheet = worksheet('income-tax-return', ['instalments' => 40]);
    expect($sheet['lines']['Loss for tax']['amount'])->toEqual(-500)
        ->and($sheet['lines']['Taxable income']['amount'])->toEqual(0)
        ->and($sheet['lines']['Tax overpaid']['amount'])->toEqual(40);
});

test('the income tax year follows the company financial year', function () {
    CompanySetting::current()->update(['fiscal_year_start' => '07-01']);

    $this->get('/accounting/reports/income-tax-return')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('period', '2026-06-30')
        ->where('data.dates.1.date', '2026-12-31'));
});

test('typed-in figures must be numbers, and sales staff can not open the returns', function () {
    $this->get('/accounting/reports/vat-return?withheld=abc')->assertSessionHasErrors('withheld');

    $sales = User::factory()->create();
    $sales->assignRole(Role::findOrCreate('sales', 'web'));
    $this->actingAs($sales)->get('/accounting/reports/vat-return')->assertForbidden();
});

test('the P9 button opens an address that exists and downloads the year, including people who left', function () {
    $employee = Employee::factory()->create(['active' => false]);
    $run = PayrollRun::create(['created_by' => $this->user->id, 'year' => 2026, 'month' => 3, 'reference' => 'PR-1', 'status' => 'paid']);
    $run->payslips()->create(['employee_id' => $employee->id, 'basic_salary' => 1000, 'gross_pay' => 1000, 'paye' => 100, 'total_deductions' => 100, 'net_pay' => 900]);
    $employee->delete();

    foreach (['resources', 'packages/kenya-payroll/resources'] as $root) {
        $page = file_get_contents(base_path("{$root}/js/pages/payroll/run.tsx"));
        expect(preg_match('/window\.open\(`([^`]+)`/', $page, $m))->toBe(1);

        $csv = $this->get(str_replace('${run.year}', '2026', $m[1]))->assertOk()->assertDownload('p9-2026.csv')->streamedContent();
        expect($csv)->toContain($employee->employee_number, '1000.00,100.00', '900.00');
    }
});
