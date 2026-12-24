<?php

namespace Sledeci\Accounting\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Sledeci\Accounting\Models\BankMatch;
use Sledeci\Accounting\Models\BankStatement;
use Sledeci\Accounting\Models\BankStatementLine;
use Sledeci\Accounting\Models\ChartOfAccount;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\JournalEntryLine;
use Sledeci\Accounting\Services\BankReconciliation;
use Sledeci\Accounting\Services\BankStatementFile;
use Sledeci\Core\Http\Controller;

class BankReconciliationController extends Controller
{
    /** shortcut: the newest unmatched lines per side; page the lists if anyone gets this far behind. */
    private const MAX_LINES = 500;

    public function __construct(private readonly BankReconciliation $bank) {}

    public function index(Request $request): Response
    {
        $accounts = ChartOfAccount::reconcilable()->orderByDesc('is_bank_account')->orderBy('code')->get();
        $account = $accounts->firstWhere('id', (int) $request->input('account')) ?? $accounts->first();
        $summary = $account ? $this->bank->summary($account) : null;
        $statement = $account
            ? $this->bank->unmatchedStatementLines($account)->orderByDesc('date')->orderByDesc('id')->limit(self::MAX_LINES)->get()
            : collect();
        $expenses = $this->expensesPaidBy($statement);

        return Inertia::render('accounting/bank-reconciliation', [
            'accounts' => $accounts->map->only(['id', 'code', 'name'])->values(),
            'account_id' => $account?->id,
            'currency' => config('accounting.functional_currency', 'KES'),
            'summary' => $summary,
            'statement_lines' => $statement->map(fn (BankStatementLine $line) => $this->statementLine($line) + ['expense' => $expenses[$line->id] ?? null]),
            'ledger_lines' => $account
                ? $this->bank->unmatchedLedgerLines($account)->with('journalEntry')
                    ->orderByDesc('id')->limit(self::MAX_LINES)->get()
                    ->map(fn (JournalEntryLine $line) => $this->ledgerLine($line))->sortByDesc('date')->values()
                : [],
            'matches' => $account
                ? BankMatch::where('account_id', $account->id)->with(['statementLines', 'ledgerLines.journalEntry'])->latest('id')->limit(100)->get()
                    ->map(fn (BankMatch $match) => [
                        'id' => $match->id,
                        'automatic' => $match->matched_by === null,
                        'posted' => $match->journal_entry_id !== null,
                        'statement' => $match->statementLines->map(fn ($line) => $this->statementLine($line)),
                        'ledger' => $match->ledgerLines->map(fn ($line) => $this->ledgerLine($line)),
                    ])
                : [],
            'last_statement' => $account
                ? $this->bank->statements($account)->latest('ends_on')->withCount('lines')->first()?->only(['id', 'file_name', 'lines_count'])
                : null,
            // Customer payments belong on their invoice, or it would stay unpaid.
            'other_accounts' => ChartOfAccount::where('is_active', true)->where('is_ar_account', false)->whereKeyNot($account?->id)
                ->orderBy('code')->get(['id', 'code', 'name', 'is_ap_account', 'is_cash_account', 'is_bank_account']),
        ]);
    }

    public function import(Request $request, int $account, BankStatementFile $file): RedirectResponse
    {
        $account = ChartOfAccount::reconcilable()->findOrFail($account);
        $first = $this->bank->statements($account)->doesntExist();

        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx', 'max:10240'],
            'starts_on' => [Rule::requiredIf($first), 'nullable', 'date', 'before_or_equal:ends_on'],
            'opening_balance' => [Rule::requiredIf($first), 'nullable', 'numeric'],
            'ends_on' => ['required', 'date', 'before_or_equal:today'],
            'closing_balance' => ['required', 'numeric'],
        ]);

        $upload = $request->file('file');
        $statement = $this->bank->import($account, $file->read($upload->getRealPath()), $data, mb_substr($upload->getClientOriginalName(), 0, 255));
        $matched = $this->bank->autoMatch($account);

        return back()->with('success', "{$statement->lines()->count()} transactions imported, {$matched} matched automatically.");
    }

    public function destroyStatement(BankStatement $statement): RedirectResponse
    {
        $this->bank->deleteStatement($statement);

        return back()->with('success', 'Statement removed.');
    }

    public function match(Request $request, int $account): RedirectResponse
    {
        $account = ChartOfAccount::reconcilable()->findOrFail($account);
        $data = $request->validate([
            'statement_lines' => ['array', 'required_without:ledger_lines'],
            'statement_lines.*' => ['integer'],
            'ledger_lines' => ['array'],
            'ledger_lines.*' => ['integer'],
            'other_account_id' => ['nullable', 'integer', Rule::notIn([$account->id]),
                Rule::exists('chart_of_accounts', 'id')->where('is_active', true)->where('is_ar_account', false)],
        ]);

        $match = $this->bank->match(
            $account, $data['statement_lines'] ?? [], $data['ledger_lines'] ?? [], ChartOfAccount::find($data['other_account_id'] ?? null),
        );

        return back()->with('success', $match->journal_entry_id ? "Matched. {$match->journalEntry->reference} was posted to the ledger." : 'Matched.');
    }

    public function autoMatch(int $account): RedirectResponse
    {
        $matched = $this->bank->autoMatch(ChartOfAccount::reconcilable()->findOrFail($account));

        return back()->with('success', $matched ? "{$matched} matched." : 'No further certain matches.');
    }

    public function undo(BankMatch $match): RedirectResponse
    {
        $this->bank->undo($match);

        return back()->with('success', 'Match undone.');
    }

    private function statementLine(BankStatementLine $line): array
    {
        return [
            'id' => $line->id,
            'date' => $line->date->toDateString(),
            'text' => $line->description ?: 'No description',
            'reference' => $line->reference,
            'amount' => BankReconciliation::signedCents($line) / 100,
        ];
    }

    private function ledgerLine(JournalEntryLine $line): array
    {
        return [
            'id' => $line->id,
            'date' => $line->journalEntry->entry_date->toDateString(),
            'text' => $line->journalEntry->memo,
            'reference' => $line->journalEntry->reference,
            'amount' => BankReconciliation::signedCents($line) / 100,
            'entry_id' => $line->journal_entry_id,
        ];
    }

    /**
     * An expense booked as money owed is missing from the bank account in the ledger when it is paid.
     * Point it out, or the payment gets booked as a second expense.
     *
     * @return array<int, string> by statement line id
     */
    private function expensesPaidBy(Collection $lines): array
    {
        $paid = $lines->where('amount', '<', 0);
        $expenses = $paid->isEmpty() ? collect() : Expense::where('posting_status', 'posted')
            ->whereHas('journalEntry.lines.account', fn ($account) => $account->where('is_ap_account', true))
            ->where('currency', config('accounting.functional_currency', 'KES'))
            ->whereIn('amount', $paid->map(fn ($line) => abs((float) $line->amount))->unique()->values())
            ->whereDate('incurred_at', '>=', $paid->min('date')->copy()->subDays(60))
            ->get();

        return $paid->mapWithKeys(function (BankStatementLine $line) use ($expenses) {
            $expense = $expenses->first(fn (Expense $expense) => (float) $expense->amount === abs((float) $line->amount)
                && $expense->incurred_at->between($line->date->copy()->subDays(60), $line->date->copy()->addDays(7)->endOfDay()));

            return [$line->id => $expense
                ? trim(($expense->vendor ?: $expense->description ?: 'Expense').', '.$expense->incurred_at->format('j M Y'))
                : null];
        })->all();
    }
}
