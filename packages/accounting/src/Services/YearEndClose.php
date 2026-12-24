<?php

namespace Sledeci\Accounting\Services;

use App\Models\CompanySetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Sledeci\Accounting\Exceptions\LedgerException;
use Sledeci\Accounting\Models\AccountingPeriod;
use Sledeci\Accounting\Models\ChartOfAccount;
use Sledeci\Accounting\Models\JournalEntry;

/**
 * Moves a finished year's profit into Retained Earnings and closes the year to new entries.
 *
 * Years close oldest first, one entry each, dated the last day of the year. Only the latest can be reopened.
 * Nothing calls this by itself: a person closes a year from Accounting > Periods.
 */
class YearEndClose
{
    public function __construct(
        private readonly PostingEngine $engine,
        private readonly FinancialStatementService $statements,
    ) {}

    /** @return array{0: Carbon, 1: Carbon}|null first and last day of the oldest year still open; null if nothing was ever posted */
    public function nextYear(): ?array
    {
        $settings = CompanySetting::current();

        if ($last = AccountingPeriod::lastClosedYear()) {
            $start = Carbon::parse($last->ends_on)->addDay();
        } else {
            $first = JournalEntry::where('status', 'posted')->min('entry_date');
            if (! $first) {
                return null;
            }
            $start = $settings->fiscalYearStart(Carbon::parse($first));
        }

        return [$start, $settings->fiscalYearStart($start)->addYear()->subDay()];
    }

    /** @param  string  $endsOn  the year the person saw on screen, so a second click can't close the year after it */
    public function close(string $endsOn): AccountingPeriod
    {
        [$start, $end] = $this->nextYear() ?? [null, null];

        if ($end?->toDateString() !== Carbon::parse($endsOn)->toDateString()) {
            throw new LedgerException('That year is not the next one to close. Refresh the page and try again.');
        }
        if ($end->gte(today())) {
            throw new LedgerException("The year can be closed after it ends on {$end->toDateString()}.");
        }
        if ($drafts = $this->draftCount($end)) {
            throw new LedgerException("{$drafts} draft journal entries are dated in this year. Post or delete them first.");
        }

        $retained = ChartOfAccount::getRetainedEarnings()
            ?? throw new LedgerException('No Retained Earnings account found in the chart of accounts.');

        if (! AccountingPeriod::forDate($end)) {
            AccountingPeriod::createFiscalYear($end);
        }

        return DB::transaction(function () use ($start, $end, $retained) {
            $lastMonth = AccountingPeriod::lockForUpdate()->find(AccountingPeriod::forDate($end)->id);

            // The unique key on this row is what stops two people closing the same year at once.
            $year = AccountingPeriod::create([
                'name' => 'FY '.($start->year === $end->year ? $end->year : "{$start->year}/{$end->format('y')}"),
                'type' => 'year',
                'fiscal_year' => $end->year,
                'period_number' => $end->month,
                'starts_on' => $start,
                'ends_on' => $end,
                'status' => 'closing',
            ]);

            $balances = $this->statements->unclosedBalances($end);
            if ($balances->isNotEmpty()) {
                $this->withMonthOpen($lastMonth, fn () => $this->postClosingEntry($year, $lastMonth, $balances->all(), $retained));
            }

            $closed = ['status' => 'closed', 'closed_at' => now(), 'closed_by' => Auth::id()];
            AccountingPeriod::where('type', 'month')->whereIn('status', ['open', 'closing'])
                ->whereDate('ends_on', '<=', $end)->update($closed);
            $year->update($closed);

            return $year;
        });
    }

    /** Undo the latest close: reverse its entry on the same date and open the year's months again. */
    public function reopen(string $endsOn): AccountingPeriod
    {
        return DB::transaction(function () use ($endsOn) {
            $year = AccountingPeriod::where('type', 'year')->where('status', 'closed')
                ->orderByDesc('ends_on')->lockForUpdate()->first();

            if ($year?->ends_on->toDateString() !== Carbon::parse($endsOn)->toDateString()) {
                throw new LedgerException('Only the last closed year can be reopened. Refresh the page and try again.');
            }
            if (AccountingPeriod::forDate($year->ends_on)?->isLocked()) {
                throw new LedgerException("{$year->name} can't be reopened because its last month is locked.");
            }

            $year->delete();
            AccountingPeriod::where('type', 'month')->where('status', 'closed')
                ->whereDate('starts_on', '>=', $year->starts_on)->whereDate('ends_on', '<=', $year->ends_on)
                ->update(['status' => 'open', 'closed_at' => null, 'closed_by' => null]);

            if ($entry = $this->closingEntry($year)) {
                $this->engine->reverse($entry, "{$year->name} reopened", Carbon::parse($year->ends_on));
            }

            return $year;
        });
    }

    public function closingEntry(AccountingPeriod $year): ?JournalEntry
    {
        return JournalEntry::where('type', 'period_close')->where('source_type', AccountingPeriod::class)
            ->where('source_id', $year->id)->where('is_reversed', false)->first();
    }

    public function draftCount(Carbon $end): int
    {
        return JournalEntry::where('status', 'draft')->whereDate('entry_date', '<=', $end)->count();
    }

    /** @param  array<int, float>  $balances  credit minus debit, by account id */
    private function postClosingEntry(AccountingPeriod $year, AccountingPeriod $month, array $balances, ChartOfAccount $retained): void
    {
        $entry = JournalEntry::create([
            'period_id' => $month->id,
            'entry_date' => $year->ends_on,
            'type' => 'period_close',
            'memo' => "Year-end close {$year->name}: profit to {$retained->name}",
            'functional_currency' => config('accounting.functional_currency', 'KES'),
            'source_type' => AccountingPeriod::class,
            'source_id' => $year->id,
            'created_by' => Auth::id(),
            'status' => 'draft',
        ]);

        $lines = $balances;
        // Expenses greater than income leave a loss, which reduces retained earnings.
        $lines[$retained->id] = -round(array_sum($balances), 4);

        $order = 0;
        foreach (array_filter($lines) as $accountId => $net) {
            $entry->lines()->create([
                'account_id' => $accountId,
                'type' => $net > 0 ? 'debit' : 'credit',
                'amount' => abs($net),
                'description' => $entry->memo,
                'line_order' => ++$order,
            ]);
        }

        $this->engine->post($entry);
    }

    /** People often close the last month before the year; the closing entry still belongs in it. */
    private function withMonthOpen(AccountingPeriod $month, callable $post): void
    {
        $status = $month->status;
        $month->update(['status' => 'closing']);
        $post();
        $month->update(['status' => $status]);
    }
}
