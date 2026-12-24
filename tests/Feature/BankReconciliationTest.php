<?php

use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Sledeci\Accounting\Exceptions\LedgerException;
use Sledeci\Accounting\Models\AccountingPeriod;
use Sledeci\Accounting\Models\BankMatch;
use Sledeci\Accounting\Models\BankStatement;
use Sledeci\Accounting\Models\BankStatementLine;
use Sledeci\Accounting\Models\ChartOfAccount;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\JournalEntry;
use Sledeci\Accounting\Models\JournalEntryLine;
use Sledeci\Accounting\Models\Payment;
use Sledeci\Accounting\Services\BankReconciliation;
use Sledeci\Accounting\Services\BankStatementFile;
use Sledeci\Accounting\Services\LedgerService;
use Sledeci\Accounting\Services\PostingEngine;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo('2027-02-10 10:00:00');
    Mail::fake();
    Queue::fake();
    $this->seed(ChartOfAccountsSeeder::class);
    $this->user = User::factory()->create(['phone' => null]);
    $this->user->assignRole(Role::findOrCreate('accountant', 'web'));
    $this->actingAs($this->user);
    $this->bank = ChartOfAccount::where('code', '1020')->sole();
});

/** Money in or out of the bank in the ledger. */
function bankEntry(string $date, float $amount, string $other = '6100'): JournalEntry
{
    static $id = 0;
    [$debit, $credit] = $amount > 0 ? ['1020', $other] : [$other, '1020'];

    return app(PostingEngine::class)->postLines('bank-test', ++$id, [
        ['account' => $debit, 'debit' => abs($amount)],
        ['account' => $credit, 'credit' => abs($amount)],
    ], ['date' => $date]);
}

/** @param list<array{0: string, 1: float, 2?: string}> $rows */
function importRows(array $rows, string $end, float $closing, ?string $start = null, ?float $opening = null): BankStatement
{
    return app(BankReconciliation::class)->import(test()->bank, array_map(fn ($row) => [
        'date' => $row[0], 'description' => $row[2] ?? 'Transaction', 'reference' => null, 'cents' => (int) round($row[1] * 100),
    ], $rows), ['starts_on' => $start, 'opening_balance' => $opening, 'ends_on' => $end, 'closing_balance' => $closing]);
}

function csv(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'statement');
    file_put_contents($path, $content);

    return $path;
}

/** The parts always add up to the difference between the two balances. */
function bankSummary(): array
{
    $s = app(BankReconciliation::class)->summary(test()->bank);
    expect(round($s['opening'] + $s['not_in_books'] - $s['not_on_statement'] + $s['booked_later'], 2))->toEqual($s['difference']);

    return $s;
}

function bankLedger(): float
{
    return test()->bank->balance();
}

// ── Reading files ─────────────────────────────────────────────────────────────

test('it reads a bank CSV with an address block, two amount columns and totals', function () {
    $rows = app(BankStatementFile::class)->read(csv(<<<'CSV'
        Example Bank Ltd,,,,,
        Account:,0123456789,,,,
        Transaction Date,Value Date,Narrative,Debit (KES),Credit (KES),Balance
        ,,Opening balance,,,"1,000.00"
        03/12/2026,03/12/2026,"PAYBILL  TLC1ABC234, Jane",,"2,500.50","3,500.50"
        13/12/2026,13/12/2026,Ledger fee,-50.00,,"3,450.50"
        ,,Totals,50.00,"2,500.50",
        CSV));

    expect($rows)->toBe([
        ['date' => '2026-12-03', 'description' => 'PAYBILL TLC1ABC234, Jane', 'reference' => null, 'cents' => 250050],
        ['date' => '2026-12-13', 'description' => 'Ledger fee', 'reference' => null, 'cents' => -5000],
    ]);
});

test('it reads an M-Pesa statement and a single amount column', function (string $csv, array $expected) {
    expect(array_map(fn ($row) => [$row['date'], $row['reference'], $row['cents']], app(BankStatementFile::class)->read(csv($csv))))->toBe($expected);
})->with([
    'M-Pesa' => [
        "Receipt No.,Completion Time,Details,Transaction Status,Paid In,Withdrawn,Balance\nTLC1ABC234,2026-12-03 14:22:11,Pay Bill,Completed,1500.00,,1500.00\nTLC1ABC235,2026-12-03 15:00:00,Charge,Completed,,-23.00,1477.00",
        [['2026-12-03', 'TLC1ABC234', 150000], ['2026-12-03', 'TLC1ABC235', -2300]],
    ],
    'signs' => ["Date,Description,Ref,Amount\n5-Dec-26,In,A1,100\n6-Dec-26,Out,A2,(40.10)\n7-Dec-26,Out,A3,40.10 DR", [['2026-12-05', 'A1', 10000], ['2026-12-06', 'A2', -4010], ['2026-12-07', 'A3', -4010]]],
    'DR/CR column' => ["Date,Description,Ref,Amount,DR/CR\n05/12/2026,In,A1,100,CR\n06/12/2026,Out,A2,40,DR", [['2026-12-05', 'A1', 10000], ['2026-12-06', 'A2', -4000]]],
    'month first, when that is the only way to read it' => ["Date,Description,Ref,Amount\n12/05/2026,In,A1,100\n12/25/2026,In,A2,100", [['2026-12-05', 'A1', 10000], ['2026-12-25', 'A2', 10000]]],
]);

test('it reads real dates from an Excel file', function () {
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([['Date', 'Details', 'Money out', 'Money in'], [Date::stringToExcel('2026-12-04'), 'Rent', 300.25, null]]);
    $path = tempnam(sys_get_temp_dir(), 'statement');
    IOFactory::createWriter($book, 'Xlsx')->save($path);

    expect(app(BankStatementFile::class)->read($path))->toBe([['date' => '2026-12-04', 'description' => 'Rent', 'reference' => null, 'cents' => -30025]]);
});

test('it refuses a file it cannot fully read', function (string $csv) {
    app(BankStatementFile::class)->read(csv($csv));
})->with(['no table' => "a,b\n1,2", 'bad date' => "Date,Details,Amount\n03/12/2026,x,5\n99/99/2026,y,6"])->throws(LedgerException::class);

// ── Importing ─────────────────────────────────────────────────────────────────

test('a statement that does not add up is refused', function () {
    expect(fn () => importRows([['2026-12-03', 500]], '2026-12-31', 1400, '2026-12-01', 1000))->toThrow(LedgerException::class, 'does not add up');
    expect(BankStatement::count())->toBe(0);
});

test('an overlapping download only adds what is new, keeping equal charges on one day', function () {
    importRows([['2026-12-03', 500], ['2026-12-10', -20], ['2026-12-10', -20]], '2026-12-10', 1460, '2026-12-01', 1000);
    importRows([['2026-12-10', -20], ['2026-12-10', -20], ['2026-12-10', -20], ['2026-12-12', 100]], '2026-12-31', 1540);

    expect(BankStatementLine::count())->toBe(5)
        ->and(fn () => importRows([], '2026-12-31', 1540))->toThrow(LedgerException::class, 'already imported')
        ->and(fn () => importRows([['2027-01-20', 10]], '2027-01-31', 1600))->toThrow(LedgerException::class, 'does not add up'); // something is missing
});

// ── Matching and the comparison ───────────────────────────────────────────────

test('certain matches are made and unclear ones are left alone', function () {
    bankEntry('2026-12-02', 500);
    bankEntry('2026-12-05', 80);
    bankEntry('2026-12-06', 80);     // two candidates for the same 80
    bankEntry('2026-12-05', 999);    // too far from the bank date
    importRows([['2026-12-04', 500], ['2026-12-07', 80], ['2026-12-30', 999]], '2026-12-31', 1579, '2026-12-01', 0);

    expect(app(BankReconciliation::class)->autoMatch($this->bank))->toBe(1);
    $summary = bankSummary();
    expect($summary['not_in_books'])->toEqual(1079)
        ->and($summary['not_on_statement'])->toEqual(1159)
        ->and($summary['difference'])->toEqual(-80);
});

test('a payment is matched by its M-Pesa code, and shows its bank date', function () {
    $invoice = Invoice::factory()->create(['subtotal' => 200, 'tax' => 0, 'total' => 200, 'currency' => 'KES', 'status' => 'issued', 'issue_date' => '2026-12-01']);
    app(LedgerService::class)->record($invoice);
    foreach (['TLC1ABC234', 'TLC1ABC999'] as $code) {
        $payment = Payment::create(['invoice_id' => $invoice->id, 'amount' => 100, 'currency' => 'KES', 'method' => 'mpesa', 'channel' => 'mpesa', 'mobile_money_code' => $code, 'paid_at' => '2026-12-03']);
        app(LedgerService::class)->record($payment);
    }
    importRows([['2026-12-04', 100, 'PAYBILL TLC1ABC999 JANE']], '2026-12-31', 100, '2026-12-01', 0);

    expect(app(BankReconciliation::class)->autoMatch($this->bank))->toBe(1)
        ->and(Payment::withBankDate()->where('mobile_money_code', 'TLC1ABC999')->value('bank_date'))->toStartWith('2026-12-04')
        ->and(Payment::withBankDate()->where('mobile_money_code', 'TLC1ABC234')->value('bank_date'))->toBeNull();
    $this->get('/payments')->assertOk();
    $this->get("/payments/{$payment->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payment.bank_date', fn ($date) => str_starts_with($date, '2026-12-04')));
});

test('a corrected entry and its reversal cancel out', function () {
    $entry = bankEntry('2026-12-02', 500);
    app(PostingEngine::class)->reverse($entry, 'wrong', Carbon::parse('2027-01-15'));
    importRows([], '2026-12-31', 0, '2026-12-01', 0);
    app(BankReconciliation::class)->autoMatch($this->bank);

    expect(bankSummary())->toMatchArray(['difference' => -500.0, 'not_on_statement' => 0.0, 'booked_later' => -500.0]);
});

test('one payroll entry matches several bank transfers', function () {
    $entry = bankEntry('2026-12-31', -900, '8100');
    importRows([['2026-12-31', -400], ['2026-12-31', -500]], '2026-12-31', 100, '2026-12-01', 1000);

    $this->post("/accounting/bank/{$this->bank->id}/matches", [
        'statement_lines' => BankStatementLine::pluck('id')->all(),
        'ledger_lines' => $entry->lines()->where('account_id', $this->bank->id)->pluck('id')->all(),
    ])->assertSessionHas('success');

    expect(bankSummary())->toMatchArray(['not_in_books' => 0.0, 'not_on_statement' => 0.0, 'opening' => 1000.0, 'difference' => 1000.0]);
});

test('a difference is posted to the chosen account, and undoing the match takes it out again', function () {
    $entry = bankEntry('2026-12-02', 1000);
    importRows([['2026-12-03', 970, 'Card settlement']], '2026-12-31', 970, '2026-12-01', 0);
    $send = ['statement_lines' => BankStatementLine::pluck('id')->all(), 'ledger_lines' => $entry->lines()->where('account_id', $this->bank->id)->pluck('id')->all()];
    $charges = ChartOfAccount::where('code', '8800')->sole();

    $this->post("/accounting/bank/{$this->bank->id}/matches", $send)->assertSessionHas('error');
    expect(BankMatch::count())->toBe(0);

    $this->post("/accounting/bank/{$this->bank->id}/matches", $send + ['other_account_id' => $charges->id])->assertSessionHas('success');
    expect($charges->balance())->toEqual(30)->and(bankLedger())->toEqual(970)->and(bankSummary()['difference'])->toEqual(0);

    $this->delete('/accounting/bank/matches/'.BankMatch::sole()->id)->assertSessionHas('success');
    expect($charges->balance())->toEqual(0)->and(bankLedger())->toEqual(1000)
        ->and(bankSummary())->toMatchArray(['not_in_books' => 970.0, 'not_on_statement' => 1000.0]);
});

test('a bank payment settles an expense that was booked as money owed', function () {
    $expense = Expense::create(['vendor' => 'Landlord', 'description' => 'Rent', 'amount' => 300, 'currency' => 'KES', 'incurred_at' => '2026-12-01']);
    $entry = app(PostingEngine::class)->postLines(Expense::class, $expense->id, [['account' => '8900', 'debit' => 300], ['account' => '3100', 'credit' => 300]], ['date' => '2026-12-01']);
    $expense->update(['journal_entry_id' => $entry->id, 'posting_status' => 'posted']);
    importRows([['2026-12-05', -300, 'RENT']], '2026-12-31', 700, '2026-12-01', 1000);
    $owed = ChartOfAccount::where('code', '3100')->sole();

    $this->get('/accounting/bank')->assertInertia(fn (AssertableInertia $page) => $page->component('accounting/bank-reconciliation', false)
        ->where('statement_lines.0.expense', 'Landlord, 1 Dec 2026'));
    $this->post("/accounting/bank/{$this->bank->id}/matches", ['statement_lines' => [BankStatementLine::sole()->id], 'other_account_id' => $owed->id])->assertSessionHas('success');

    expect($owed->balance())->toEqual(0)
        ->and(ChartOfAccount::where('code', '8900')->sole()->balance())->toEqual(300)
        ->and(bankLedger())->toEqual(-300);
});

test('an expense really paid in cash moves out of the bank account', function () {
    $lines = bankEntry('2026-12-02', -250, '8900')->lines()->where('account_id', $this->bank->id)->pluck('id')->all();
    importRows([], '2026-12-31', 0, '2026-12-01', 0);
    $move = fn (string $code) => $this->post("/accounting/bank/{$this->bank->id}/matches", ['ledger_lines' => $lines, 'other_account_id' => ChartOfAccount::where('code', $code)->sole()->id]);

    $move('8800')->assertSessionHas('error'); // not somewhere money can be
    $move('1010')->assertSessionHas('success');

    expect(bankLedger())->toEqual(0)->and(bankSummary()['difference'])->toEqual(0)
        ->and(ChartOfAccount::where('code', '1010')->sole()->balance())->toEqual(-250)
        ->and(ChartOfAccount::where('code', '8900')->sole()->balance())->toEqual(250);
});

test('a bank line in a closed month is posted today', function () {
    importRows([['2026-12-05', -50, 'Fee']], '2026-12-31', 950, '2026-12-01', 1000);
    AccountingPeriod::createFiscalYear(Carbon::parse('2026-12-05'));
    AccountingPeriod::forDate(Carbon::parse('2026-12-05'))->update(['status' => 'closed']);

    $match = app(BankReconciliation::class)->match($this->bank, BankStatementLine::pluck('id')->all(), [], ChartOfAccount::where('code', '8800')->sole());

    expect($match->journalEntry->entry_date->toDateString())->toBe('2027-02-10')->and(bankSummary()['booked_later'])->toEqual(-50);
});

test('older entries explain the opening difference', function () {
    bankEntry('2026-11-10', 700);
    importRows([], '2026-12-31', 1000, '2026-12-01', 1000);
    expect(bankSummary())->toMatchArray(['opening' => 300.0, 'not_on_statement' => 0.0, 'difference' => 300.0]);

    bankEntry('2026-11-01', 300, '5100');
    expect(bankSummary()['difference'])->toEqual(0);
});

test('lines cannot be matched twice or taken from another account', function () {
    $entry = bankEntry('2026-12-02', 500);
    importRows([['2026-12-04', 500]], '2026-12-31', 500, '2026-12-01', 0);
    app(BankReconciliation::class)->autoMatch($this->bank);
    $ledger = $entry->lines()->where('account_id', '!=', $this->bank->id)->pluck('id')->all();

    $this->post("/accounting/bank/{$this->bank->id}/matches", ['statement_lines' => [BankStatementLine::sole()->id], 'ledger_lines' => $ledger])->assertSessionHas('error');
    $this->post("/accounting/bank/{$ledger[0]}/auto-match")->assertNotFound();
    expect(BankMatch::count())->toBe(1);
});

test('only the latest statement can be removed, and its matches go with it', function () {
    bankEntry('2026-12-02', 500);
    $first = importRows([['2026-12-04', 500]], '2026-12-31', 500, '2026-12-01', 0);
    $second = importRows([['2027-01-04', -10]], '2027-01-31', 490);
    app(BankReconciliation::class)->autoMatch($this->bank);

    $this->delete("/accounting/bank/statements/{$first->id}")->assertSessionHas('error');
    $this->delete("/accounting/bank/statements/{$second->id}")->assertSessionHas('success');
    $this->delete("/accounting/bank/statements/{$first->id}")->assertSessionHas('success');
    expect(BankStatementLine::count())->toBe(0)->and(BankMatch::count())->toBe(0)
        ->and(JournalEntryLine::whereNotNull('bank_match_id')->count())->toBe(0);
});

test('a file is uploaded, imported and matched from the page', function () {
    bankEntry('2026-12-02', 500);
    $upload = fn (array $data) => $this->post("/accounting/bank/{$this->bank->id}/statements", $data + [
        'file' => UploadedFile::fake()->createWithContent('dec.csv', "Date,Details,Money out,Money in\n03/12/2026,Deposit,,500.00\n04/12/2026,Fee,20.00,"),
        'ends_on' => '2026-12-31', 'closing_balance' => 480,
    ]);

    $upload([])->assertSessionHasErrors(['starts_on', 'opening_balance']);
    $upload(['starts_on' => '2026-12-01', 'opening_balance' => 0])->assertSessionHasNoErrors()->assertSessionHas('success', '2 transactions imported, 1 matched automatically.');

    $this->get('/accounting/bank')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('statement_lines', 1)->has('ledger_lines', 0)->has('matches', 1)->where('summary.difference', -20));
});

test('an auditor can look but not change, and sales cannot look', function () {
    $as = function (string $role) {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role, 'web'));

        return $this->actingAs($user);
    };

    $as('auditor')->get('/accounting/bank')->assertOk();
    $as('auditor')->post("/accounting/bank/{$this->bank->id}/auto-match")->assertForbidden();
    $as('sales')->get('/accounting/bank')->assertForbidden();
});
