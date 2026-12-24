<?php

namespace Sledeci\Accounting\Http\Controllers;

use App\Models\CompanySetting;
use Sledeci\Core\Contracts\PendingLedgerEntries;
use Sledeci\Core\Http\Controller;
use Sledeci\Accounting\Models\AccountingPeriod;
use Sledeci\Accounting\Models\ExchangeRate;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\JournalEntry;
use Sledeci\Accounting\Models\Payment;
use Sledeci\Accounting\Services\FinancialStatementService;
use Sledeci\Accounting\Services\TaxReturnService;
use Sledeci\Accounting\Services\YearEndClose;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class FinancialReportsController extends Controller
{
    public function __construct(
        protected FinancialStatementService $fs,
        private ?PendingLedgerEntries $payroll = null,
    ) {
    }

    public function trialBalance(Request $request): Response
    {
        $asOf = Carbon::parse($request->as_of ?? now());

        return Inertia::render('reports/trial-balance', [
            'data'    => $this->fs->trialBalance($asOf),
            'as_of'   => $asOf->toDateString(),
            'periods' => $this->periodOptions(),
        ]);
    }

    public function profitAndLoss(Request $request): Response
    {
        $from = Carbon::parse($request->from ?? CompanySetting::current()->fiscalYearStart(now()));
        $to   = Carbon::parse($request->to   ?? now());

        return Inertia::render('reports/profit-loss', [
            'data'    => $this->fs->profitAndLoss($from, $to),
            'from'    => $from->toDateString(),
            'to'      => $to->toDateString(),
            'periods' => $this->periodOptions(),
        ]);
    }

    public function balanceSheet(Request $request): Response
    {
        $asOf = Carbon::parse($request->as_of ?? now());

        return Inertia::render('reports/balance-sheet', [
            'data'  => $this->fs->balanceSheet($asOf),
            'as_of' => $asOf->toDateString(),
        ]);
    }

    public function cashFlows(Request $request): Response
    {
        $from = Carbon::parse($request->from ?? CompanySetting::current()->fiscalYearStart(now()));
        $to   = Carbon::parse($request->to   ?? now());

        return Inertia::render('reports/cash-flows', [
            'data' => $this->fs->cashFlows($from, $to),
            'from' => $from->toDateString(),
            'to'   => $to->toDateString(),
        ]);
    }

    // ── Tax return worksheets ─────────────────────────────────────────────────

    public function vatReturn(Request $request, TaxReturnService $returns): Response
    {
        $thisMonth = Carbon::parse(now('Africa/Nairobi')->format('Y-m-01'));
        $data = $request->validate(['period' => 'nullable|date_format:Y-m', ...$this->enteredRules($returns::VAT_FIELDS)]);
        $month = isset($data['period']) ? Carbon::createFromFormat('!Y-m', $data['period']) : $thisMonth->copy()->subMonth();

        return Inertia::render('reports/tax-return', [
            'title' => 'VAT return',
            'path' => '/accounting/reports/vat-return',
            'period' => $month->format('Y-m'),
            'periods' => collect(range(0, 23))->map(fn ($i) => $thisMonth->copy()->subMonths($i))
                ->map(fn ($m) => ['value' => $m->format('Y-m'), 'label' => $m->format('F Y')]),
            'data' => $returns->vat($month, $data),
        ]);
    }

    public function incomeTaxReturn(Request $request, TaxReturnService $returns): Response
    {
        $data = $request->validate(['period' => 'nullable|date_format:Y-m-d', ...$this->enteredRules($returns::INCOME_TAX_FIELDS)]);
        $settings = CompanySetting::current();
        $thisYear = $settings->fiscalYearStart(now());
        $start = isset($data['period']) ? $settings->fiscalYearStart(Carbon::parse($data['period'])) : $thisYear->copy()->subYear();
        $end = $start->copy()->addYear()->subDay();

        return Inertia::render('reports/tax-return', [
            'title' => 'Company income tax return',
            'path' => '/accounting/reports/income-tax-return',
            'period' => $end->toDateString(),
            'periods' => collect(range(-1, 5))->map(fn ($i) => $thisYear->copy()->subYears($i)->subDay())
                ->map(fn ($e) => ['value' => $e->toDateString(), 'label' => 'Year ended '.$e->format('j F Y')]),
            'data' => $returns->incomeTax($start, $end, $data, $this->notInLedger($end)),
        ]);
    }

    /** @param  list<string>  $fields */
    private function enteredRules(array $fields): array
    {
        return array_fill_keys($fields, 'nullable|numeric|min:0|max:999999999999');
    }

    public function exchangeRates(Request $request): Response
    {
        $rates = ExchangeRate::with('enteredBy')
            ->orderByDesc('rate_date')
            ->paginate(30);

        return Inertia::render('accounting/exchange-rates', [
            'rates' => $rates,
        ]);
    }

    public function storeExchangeRate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_currency' => 'required|string|size:3',
            'to_currency'   => 'required|string|size:3',
            'rate'          => 'required|numeric|min:0.0001',
            'rate_type'     => 'required|in:spot,average,closing',
            'rate_date'     => 'required|date',
            'source'        => 'nullable|string|max:50',
        ]);

        ExchangeRate::updateOrCreate(
            [
                'from_currency' => strtoupper($data['from_currency']),
                'to_currency'   => strtoupper($data['to_currency']),
                'rate_date'     => $data['rate_date'],
                'rate_type'     => $data['rate_type'],
            ],
            array_merge($data, ['entered_by' => Auth::id()])
        );

        return back()->with('success', 'Exchange rate saved.');
    }

    public function periods(YearEndClose $yearEnd): Response
    {
        [$start, $end] = $yearEnd->nextYear() ?? [null, null];
        $last = AccountingPeriod::lastClosedYear();

        return Inertia::render('accounting/periods', [
            'periods'   => AccountingPeriod::where('type', 'month')->orderByDesc('starts_on')->get(),
            'next_year' => $end ? [
                'starts_on' => $start->toDateString(),
                'ends_on'   => $end->toDateString(),
                'has_ended' => $end->lt(today()),
                'profit'    => $this->fs->unclosedProfit($end),
                'drafts'    => $yearEnd->draftCount($end),
                'not_in_ledger' => $this->notInLedger($end),
            ] : null,
            'last_year' => $last ? [
                'name'     => $last->name,
                'ends_on'  => $last->ends_on->toDateString(),
                'entry_id' => $yearEnd->closingEntry($last)?->id,
            ] : null,
        ]);
    }

    public function closeYear(Request $request, YearEndClose $yearEnd): RedirectResponse
    {
        $year = $yearEnd->close($request->validate(['ends_on' => 'required|date'])['ends_on']);

        return back()->with('success', "{$year->name} is closed and its profit is in Retained Earnings.");
    }

    public function reopenYear(Request $request, YearEndClose $yearEnd): RedirectResponse
    {
        $year = $yearEnd->reopen($request->validate(['ends_on' => 'required|date'])['ends_on']);

        return back()->with('success', "{$year->name} is open again. Close it once your changes are in.");
    }

    public function createPeriods(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fiscal_year'  => 'required|integer|min:2020|max:2099',
        ]);

        AccountingPeriod::createFiscalYear(Carbon::create($data['fiscal_year'], 1, 1));

        return back()->with('success', "12 monthly periods created for fiscal year {$data['fiscal_year']}.");
    }

    public function closePeriod(Request $request, AccountingPeriod $period): RedirectResponse
    {
        if ($period->isLocked() || ($period->isClosed() && ! $request->lock)) {
            return back()->with('error', 'Period is already closed.');
        }

        if (JournalEntry::where('period_id', $period->id)->where('status', 'draft')->exists()) {
            return back()->with('error', 'Period has unposted draft entries. Post or void them first.');
        }

        $period->update([
            'status'    => $request->lock ? 'locked' : 'closed',
            'closed_at' => now(),
            'closed_by' => Auth::id(),
        ]);

        return back()->with('success', "Period '{$period->name}' " . ($request->lock ? 'locked' : 'closed') . '.');
    }

    private function notInLedger(Carbon $end): int
    {
        return Invoice::readyForLedger()->whereDate('issue_date', '<=', $end)->count()
            + Payment::awaitingLedger()->whereDate('paid_at', '<=', $end)->count()
            + Expense::readyForLedger()->whereDate('incurred_at', '<=', $end)->count()
            + ($this->payroll?->pendingCount($end) ?? 0);
    }

    private function periodOptions(): array
    {
        return AccountingPeriod::where('type', 'month')->orderByDesc('starts_on')
            ->limit(24)
            ->get(['id', 'name', 'starts_on', 'ends_on', 'status'])
            ->toArray();
    }
}
