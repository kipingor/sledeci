<?php

use App\Models\CompanySetting;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Sledeci\Accounting\Models\AccountingPeriod;
use Sledeci\Accounting\Models\ChartOfAccount;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\JournalEntry;
use Sledeci\Accounting\Services\FinancialStatementService;
use Sledeci\Accounting\Services\PostingEngine;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo('2027-02-10 10:00:00');
    Mail::fake();
    Queue::fake();
    $this->seed(ChartOfAccountsSeeder::class);
    $this->user = User::factory()->create(['phone' => null]);
    $this->user->assignRole(Role::findOrCreate('super-admin', 'web'));
    $this->actingAs($this->user);
});

/** Post an entry: book('2026-03-01', '1020', '6100', 500) debits the bank and credits revenue. */
function book(string $date, string $debit, string $credit, float $amount): JournalEntry
{
    static $id = 0;

    return app(PostingEngine::class)->postLines('test', ++$id, [
        ['account' => $debit, 'debit' => $amount],
        ['account' => $credit, 'credit' => $amount],
    ], ['date' => $date]);
}

/** A first year: 1,000 share capital, 800 income, 300 costs, an asset with 100 depreciation. Profit 400. */
function firstYear(): void
{
    book('2026-01-01', '1020', '5100', 1000);
    book('2026-03-01', '1100', '6100', 800);
    book('2026-05-01', '8900', '3100', 300);
    book('2026-06-01', '2120', '1020', 600);
    book('2026-12-31', '8600', '2190', 100);
}

function balanceSheet(string $asOf): array
{
    $sheet = app(FinancialStatementService::class)->balanceSheet(Carbon::parse($asOf));
    expect($sheet['is_balanced'])->toBeTrue()
        ->and($sheet['total_assets'])->toBe($sheet['total_liabilities_equity']);

    return $sheet;
}

function yearProfit(string $from, string $to): float
{
    return app(FinancialStatementService::class)->profitAndLoss(Carbon::parse($from), Carbon::parse($to))['net_profit'];
}

function accountTotal(string $code): float
{
    return ChartOfAccount::where('code', $code)->sole()->balance();
}

function closeYear(string $end = '2026-12-31')
{
    return test()->post('/accounting/periods/close-year', ['ends_on' => $end]);
}

test('the balance sheet shows assets, takes off depreciation and balances', function () {
    firstYear();
    $sheet = balanceSheet('2026-12-31');

    expect($sheet['current_assets']['total'])->toEqual(1200)      // bank 400, receivable 800
        ->and($sheet['non_current_assets']['total'])->toEqual(500) // 600 less 100
        ->and($sheet['total_liabilities'])->toEqual(300)
        ->and($sheet['current_year_earnings'])->toEqual(400);
});

test('an account with an unusual sub-type still reaches the balance sheet', function () {
    ChartOfAccount::where('code', '1020')->update(['sub_type' => 'other']);
    book('2026-01-01', '1020', '5100', 1000);

    expect(balanceSheet('2026-12-31')['total_assets'])->toEqual(1000);
});

test('before closing, last year is shown separately and the sheet still balances', function () {
    firstYear();
    book('2027-01-15', '1100', '6100', 50);
    $sheet = balanceSheet('2027-02-01');

    expect($sheet['prior_year_earnings'])->toEqual(400)
        ->and($sheet['current_year_earnings'])->toEqual(50);
});

test('closing carries the profit forward and year two starts from zero', function () {
    firstYear();
    closeYear()->assertSessionHas('success');

    expect(accountTotal('5200'))->toEqual(400)
        ->and(accountTotal('6100'))->toEqual(0)
        ->and(accountTotal('8900'))->toEqual(0)
        ->and(yearProfit('2026-01-01', '2026-12-31'))->toEqual(400) // the report for the year is unchanged
        ->and(balanceSheet('2026-12-31')['current_year_earnings'])->toEqual(0)
        ->and(balanceSheet('2026-06-30')['current_year_earnings'])->toEqual(500);

    book('2027-01-15', '1100', '6100', 50);
    $sheet = balanceSheet('2027-02-01');
    expect($sheet['prior_year_earnings'])->toEqual(0)
        ->and($sheet['current_year_earnings'])->toEqual(50)
        ->and($sheet['total_equity'])->toEqual(1450);

    $this->travelTo('2028-01-05');
    closeYear('2027-12-31')->assertSessionHas('success');
    expect(accountTotal('5200'))->toEqual(450);
    balanceSheet('2028-01-05');
});

test('a loss reduces retained earnings', function () {
    book('2026-05-01', '8900', '3100', 300);
    closeYear()->assertSessionHas('success');

    expect(accountTotal('5200'))->toEqual(-300);
    balanceSheet('2027-01-31');
});

test('nothing can be dated in a closed year, even through an open period', function () {
    firstYear();
    closeYear();

    expect(fn () => book('2026-06-01', '1100', '6100', 10))->toThrow(RuntimeException::class, 'closed')
        ->and(fn () => book('2025-06-01', '1100', '6100', 10))->toThrow(RuntimeException::class, 'closed');

    book('2027-01-15', '1100', '6100', 50);
    $entry = JournalEntry::where('type', 'manual')->latest('id')->first();
    $entry->update(['status' => 'draft', 'entry_date' => '2026-06-01']); // January's period, last year's date
    $this->post("/accounting/journal/{$entry->id}/post")->assertSessionHas('error');
});

test('cancelling an invoice from a closed year lands in the current year', function () {
    $invoice = Invoice::factory()->create([
        'client_id' => $this->user->id, 'project_id' => null, 'currency' => 'KES', 'status' => 'draft',
        'issue_date' => '2026-12-10', 'subtotal' => 1000, 'tax' => 0, 'total' => 1000,
    ]);
    $invoice->update(['status' => 'issued']);
    closeYear();

    $this->post("/invoices/{$invoice->id}/cancel")->assertSessionHas('success');

    expect(accountTotal('5200'))->toEqual(1000)
        ->and(yearProfit('2027-01-01', '2027-02-10'))->toEqual(-1000);
    balanceSheet('2027-02-10');
});

test('a year closes once, only after it ends, and only without drafts', function () {
    firstYear();
    $draft = book('2026-07-01', '1100', '6100', 5);
    $draft->update(['status' => 'draft']);
    closeYear()->assertSessionHas('error');
    $draft->delete();

    closeYear()->assertSessionHas('success');
    closeYear()->assertSessionHas('error');
    closeYear('2027-12-31')->assertSessionHas('error');

    expect(JournalEntry::where('type', 'period_close')->count())->toBe(1);
});

test('years left open close oldest first', function () {
    book('2025-03-01', '1100', '6100', 100);
    book('2026-03-01', '1100', '6100', 200);

    closeYear('2026-12-31')->assertSessionHas('error');
    closeYear('2025-12-31')->assertSessionHas('success');
    expect(accountTotal('5200'))->toEqual(100)
        ->and(balanceSheet('2027-01-31')['prior_year_earnings'])->toEqual(200);

    closeYear('2026-12-31')->assertSessionHas('success');
    expect(accountTotal('5200'))->toEqual(300);
});

test('a year with a month already closed can close, and reopening undoes it', function () {
    firstYear();
    AccountingPeriod::where('period_number', 12)->where('fiscal_year', 2026)->update(['status' => 'closed']);
    closeYear()->assertSessionHas('success');
    expect(AccountingPeriod::where('type', 'month')->where('fiscal_year', 2026)->where('status', 'closed')->count())->toBe(12);

    $closing = JournalEntry::where('type', 'period_close')->sole();
    $this->post("/accounting/journal/{$closing->id}/reverse", ['memo' => 'oops'])->assertSessionHas('error');

    $this->post('/accounting/periods/reopen-year', ['ends_on' => '2026-12-31'])->assertSessionHas('success');
    expect(accountTotal('5200'))->toEqual(0)
        ->and(yearProfit('2026-01-01', '2026-12-31'))->toEqual(400)
        ->and(balanceSheet('2026-12-31')['current_year_earnings'])->toEqual(400);

    book('2026-12-31', '8900', '3200', 40);
    closeYear()->assertSessionHas('success');
    expect(accountTotal('5200'))->toEqual(360);
});

test('locking the last month makes the close final', function () {
    firstYear();
    closeYear();
    $december = AccountingPeriod::where('type', 'month')->whereDate('starts_on', '2026-12-01')->sole();
    $this->post("/accounting/periods/{$december->id}/close", ['lock' => true])->assertSessionHas('success');

    $this->post('/accounting/periods/reopen-year', ['ends_on' => '2026-12-31'])->assertSessionHas('error');
    expect(accountTotal('5200'))->toEqual(400);
});

test('a July to June company closes at the end of June', function () {
    book('2026-02-01', '1100', '6100', 70); // months exist under the calendar year first
    CompanySetting::current()->update(['fiscal_year_start' => '07-01']);
    book('2026-08-01', '1100', '6100', 30);
    book('2027-01-01', '1100', '6100', 5);
    book('2027-07-01', '1100', '6100', 1);

    expect(AccountingPeriod::where('type', 'month')->whereDate('starts_on', '2027-01-01')->count())->toBe(1)
        ->and(balanceSheet('2027-02-01'))->toMatchArray(['prior_year_earnings' => 70.0, 'current_year_earnings' => 35.0]);

    closeYear('2026-06-30')->assertSessionHas('success');
    expect(accountTotal('5200'))->toEqual(70);
    closeYear('2027-06-30')->assertSessionHas('error'); // not over yet
});

test('the periods page says what closing would do', function () {
    firstYear();
    Invoice::factory()->create(['client_id' => $this->user->id, 'project_id' => null, 'status' => 'issued', 'issue_date' => '2026-11-01']);

    $this->get('/accounting/periods')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('next_year.ends_on', '2026-12-31')->where('next_year.has_ended', true)
        ->where('next_year.profit', 400)->where('next_year.not_in_ledger', 1)
        ->where('last_year', null)->has('periods', 12));

    closeYear();
    $this->get('/accounting/periods')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('next_year.ends_on', '2027-12-31')->where('next_year.has_ended', false)
        ->where('last_year.name', 'FY 2026')->has('periods', 12));
});

test('only people who keep the books can close a year', function () {
    firstYear();
    $sales = User::factory()->create();
    $sales->assignRole(Role::findOrCreate('sales', 'web'));

    $this->actingAs($sales)->post('/accounting/periods/close-year', ['ends_on' => '2026-12-31']);

    expect(AccountingPeriod::lastClosedYear())->toBeNull();
});
