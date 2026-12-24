<?php

namespace Sledeci\Accounting\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Sledeci\Accounting\Exceptions\LedgerException;
use Sledeci\Accounting\Models\AccountingPeriod;
use Sledeci\Accounting\Models\BankMatch;
use Sledeci\Accounting\Models\BankStatement;
use Sledeci\Accounting\Models\BankStatementLine;
use Sledeci\Accounting\Models\ChartOfAccount;
use Sledeci\Accounting\Models\JournalEntry;
use Sledeci\Accounting\Models\JournalEntryLine;
use Sledeci\Accounting\Models\Payment;

/**
 * Compares the bank's statement with a bank account in the ledger.
 *
 * Statements are imported in date order without gaps, and each match has the same total on both sides.
 * Together those mean the difference between the two balances is always fully explained by summary().
 */
class BankReconciliation
{
    /** Days between the ledger date and the bank date for an automatic match by amount alone. */
    private const MATCH_DAYS = 7;

    public function __construct(private readonly PostingEngine $engine) {}

    /**
     * @param  list<array{date: string, description: string, reference: ?string, cents: int}>  $rows  from BankStatementFile
     * @param  array{ends_on: string, closing_balance: numeric, starts_on?: ?string, opening_balance?: ?numeric}  $data
     */
    public function import(ChartOfAccount $account, array $rows, array $data, ?string $fileName = null): BankStatement
    {
        return DB::transaction(function () use ($account, $rows, $data, $fileName) {
            ChartOfAccount::whereKey($account->id)->lockForUpdate()->first(); // one import at a time

            $last = $this->statements($account)->latest('ends_on')->first();
            $end = Carbon::parse($data['ends_on'])->toDateString();

            if ($last && $end <= $last->ends_on->toDateString()) {
                throw new LedgerException("Statements are already imported up to {$last->ends_on->toDateString()}. The next one must end after that.");
            }

            $start = $last ? $last->ends_on->copy()->addDay()->toDateString() : Carbon::parse($data['starts_on'])->toDateString();
            $first = $last ? $this->statements($account)->min('starts_on') : $start;
            $first = Carbon::parse($first)->toDateString();
            $opening = $last ? $last->closing_balance : $data['opening_balance'];

            if ($late = collect($rows)->firstWhere(fn ($row) => $row['date'] > $end)) {
                throw new LedgerException("The file has a transaction on {$late['date']}, after the end date you entered.");
            }

            // Downloads often overlap the last one. Count, because two equal charges on one day are both real.
            $known = $last
                ? BankStatementLine::forAccount($account)->whereDate('date', '>=', collect($rows)->min('date') ?? $end)->get()
                    ->countBy(fn ($line) => $line->date->toDateString().'|'.self::cents($line->amount))->all()
                : [];
            $new = collect($rows)->filter(function ($row) use ($first, &$known) {
                $key = $row['date'].'|'.$row['cents'];

                return $row['date'] >= $first && ($known[$key] = ($known[$key] ?? 0) - 1) < 0;
            });

            $total = self::cents($opening) + $new->sum('cents');
            if ($total !== self::cents($data['closing_balance'])) {
                throw new LedgerException(sprintf(
                    'The statement does not add up, so nothing was imported. It opens at %s and the file has %d new transactions, which gives %s, not the closing balance of %s. Check the balances and that the file covers every day from %s.',
                    number_format((float) $opening, 2), $new->count(), number_format($total / 100, 2),
                    number_format((float) $data['closing_balance'], 2), $start,
                ));
            }

            $statement = BankStatement::create([
                'account_id' => $account->id,
                'starts_on' => $start,
                'ends_on' => $end,
                'opening_balance' => $opening,
                'closing_balance' => $data['closing_balance'],
                'file_name' => $fileName,
                'imported_by' => Auth::id(),
            ]);
            $statement->lines()->createMany($new->map(fn ($row) => [
                'date' => $row['date'],
                'description' => $row['description'],
                'reference' => $row['reference'],
                'amount' => $row['cents'] / 100,
            ]));

            return $statement;
        });
    }

    /** Remove the latest statement and undo its matches, for a file imported by mistake. */
    public function deleteStatement(BankStatement $statement): void
    {
        DB::transaction(function () use ($statement) {
            if ($this->statements($statement->account)->whereDate('ends_on', '>', $statement->ends_on)->exists()) {
                throw new LedgerException('Only the latest statement can be removed.');
            }

            BankMatch::whereIn('id', $statement->lines()->whereNotNull('bank_match_id')->select('bank_match_id'))
                ->get()->each(fn (BankMatch $match) => $this->undo($match));
            $statement->delete();
        });
    }

    // ── Matching ──────────────────────────────────────────────────────────────

    /**
     * Match lines a person picked. If the two sides differ, the difference is posted to the other
     * account given: bank charges, interest, or money owed that this payment settled.
     *
     * Ledger lines alone can only be moved to another cash or bank account. Payments and expenses all post to
     * the main bank account, so one that was really cash or M-Pesa will never be on its statement.
     */
    public function match(ChartOfAccount $account, array $statementIds, array $ledgerIds, ?ChartOfAccount $other = null): BankMatch
    {
        return DB::transaction(function () use ($account, $statementIds, $ledgerIds, $other) {
            $statement = $this->unmatchedStatementLines($account)->whereKey($statementIds)->lockForUpdate()->get();
            $ledger = $this->unmatchedLedgerLines($account)->whereKey($ledgerIds)->lockForUpdate()->get();

            if ($statement->count() !== count(array_unique($statementIds)) || $ledger->count() !== count(array_unique($ledgerIds))) {
                throw new LedgerException('Some of these lines were matched in the meantime. Refresh the page and try again.');
            }

            $difference = self::total($statement) - self::total($ledger);
            if ($difference !== 0 && (! $other || ($statement->isEmpty() && ! $other->is_cash_account && ! $other->is_bank_account))) {
                throw new LedgerException('The two sides differ by '.number_format(abs($difference) / 100, 2).'.');
            }

            $match = $this->link($account, $statement, $ledger, Auth::id());
            if ($difference !== 0) {
                $this->postDifference($match, $account, $other, $difference, $statement, $ledger);
            }

            return $match;
        });
    }

    /** Undo a match. An entry that was posted for the difference is reversed. */
    public function undo(BankMatch $match): void
    {
        DB::transaction(function () use ($match) {
            $entry = $match->journalEntry;
            $match->delete();

            if ($entry && ! $entry->is_reversed) {
                $this->orRefuse(fn () => $this->engine->reverse($entry, 'Bank match undone', $this->openDate($entry->entry_date)));
            }
            $this->matchReversals($match->account);
        });
    }

    /** Match what is certain. Anything with two possible answers is left for a person. */
    public function autoMatch(ChartOfAccount $account): int
    {
        return DB::transaction(function () use ($account) {
            ChartOfAccount::whereKey($account->id)->lockForUpdate()->first();
            $this->matchReversals($account);

            return $this->matchByCode($account) + $this->matchByAmount($account);
        });
    }

    /** A corrected entry and its reversal cancel out and never reach the bank. */
    private function matchReversals(ChartOfAccount $account): void
    {
        $unmatched = $this->unmatchedLedgerLines($account)->with('journalEntry')->get()->groupBy('journal_entry_id');

        foreach ($unmatched as $lines) {
            $entry = $lines->first()->journalEntry;
            $pair = $lines->concat($unmatched[$entry->reversed_by] ?? []);

            if ($entry->is_reversal && $pair->count() > $lines->count() && self::total($pair) === 0) {
                $this->link($account, collect(), $pair, null);
            }
        }
    }

    /** The bank's text contains the payment's M-Pesa code or reference, and the amount agrees. */
    private function matchByCode(ChartOfAccount $account): int
    {
        $byAmount = $this->unmatchedStatementLines($account)->get()->groupBy(fn ($line) => self::signedCents($line));
        $matched = 0;

        $payments = $this->unmatchedLedgerLines($account)->with('journalEntry.source')
            ->whereRelation('journalEntry', 'source_type', Payment::class)->get();

        foreach ($payments as $ledger) {
            $payment = $ledger->journalEntry->source;
            // Short or wordy references ("cash", "Inv 12") appear in unrelated lines.
            $codes = array_filter(
                [$payment?->mobile_money_code, $payment?->reference],
                fn ($code) => strlen((string) $code) >= 6 && preg_match('/\d/', $code),
            );
            $hits = ($byAmount[self::signedCents($ledger)] ?? collect())
                ->filter(fn ($line) => collect($codes)->contains(
                    fn ($code) => preg_match('/(?<![A-Z0-9])'.preg_quote($code, '/').'(?![A-Z0-9])/i', "{$line->description} {$line->reference}"),
                ));

            if ($hits->count() === 1 && ! $hits->first()->bank_match_id) {
                $this->link($account, $hits, collect([$ledger]), null);
                $matched++;
            }
        }

        return $matched;
    }

    /** The same amount within a few days, where neither side has a second candidate. */
    private function matchByAmount(ChartOfAccount $account): int
    {
        $start = $this->statements($account)->min('starts_on');
        if (! $start) {
            return 0;
        }

        $statement = $this->unmatchedStatementLines($account)->get()->groupBy(fn ($line) => self::signedCents($line));
        // Entries from before the first statement are most likely in its opening balance already.
        $ledger = $this->unmatchedLedgerLines($account)->with('journalEntry')
            ->whereHas('journalEntry', fn (Builder $entry) => $entry->whereDate('entry_date', '>=', $start))
            ->get()->groupBy(fn ($line) => self::signedCents($line));

        $near = fn ($line, $entryLine) => $line->date->diffInDays($entryLine->journalEntry->entry_date, true) <= self::MATCH_DAYS;
        $pairs = [];
        foreach ($statement as $cents => $lines) {
            foreach ($lines as $line) {
                $candidates = ($ledger[$cents] ?? collect())->filter(fn ($entryLine) => $near($line, $entryLine));
                if ($candidates->count() === 1
                    && $lines->filter(fn ($other) => $near($other, $candidates->first()))->count() === 1) {
                    $pairs[] = [$line, $candidates->first()];
                }
            }
        }

        foreach ($pairs as [$line, $entryLine]) {
            $this->link($account, collect([$line]), collect([$entryLine]), null);
        }

        return count($pairs);
    }

    private function link(ChartOfAccount $account, Collection $statement, Collection $ledger, ?int $userId): BankMatch
    {
        $match = BankMatch::create(['account_id' => $account->id, 'matched_by' => $userId]);
        $statement->concat($ledger)->each(fn ($line) => $line->forceFill(['bank_match_id' => $match->id])->save());

        return $match;
    }

    private function postDifference(BankMatch $match, ChartOfAccount $account, ChartOfAccount $other, int $difference, Collection $statement, Collection $ledger): void
    {
        $line = $statement->sortByDesc('date')->first();
        $entry = $ledger->first()?->journalEntry;
        $date = $line ? $line->date : $entry->entry_date;
        $amount = abs($difference) / 100;
        $memo = mb_substr($line ? "Bank: {$line->description}" : "Moved to {$other->name}: {$entry->memo}", 0, 255);
        [$debit, $credit] = $difference > 0 ? [$account, $other] : [$other, $account];

        $entry = $this->orRefuse(fn () => $this->engine->postLines(BankMatch::class, $match->id, [
            ['account' => $debit->code, 'debit' => $amount, 'memo' => $memo],
            ['account' => $credit->code, 'credit' => $amount, 'memo' => $memo],
        ], ['date' => $this->openDate($date), 'memo' => $memo]));

        $entry->lines()->where('account_id', $account->id)->update(['bank_match_id' => $match->id]);
        $match->update(['journal_entry_id' => $entry->id]);
    }

    // ── The comparison ────────────────────────────────────────────────────────

    /**
     * Both balances on the last statement's end date, and what makes up the difference:
     * difference = opening + not_in_books - not_on_statement + booked_later.
     *
     * @return array<string, mixed>|null null until a statement is imported
     */
    public function summary(ChartOfAccount $account): ?array
    {
        $first = $this->statements($account)->oldest('ends_on')->first();
        $last = $this->statements($account)->latest('ends_on')->first();
        if (! $last) {
            return null;
        }

        $dated = fn (Builder $lines, string $operator, CarbonInterface $date) => $lines
            ->whereHas('journalEntry', fn (Builder $entry) => $entry->whereDate('entry_date', $operator, $date));
        $sum = fn (Builder $lines) => (float) $lines->sum(DB::raw("CASE WHEN type = 'debit' THEN amount ELSE -amount END"));

        $books = $sum($dated($this->ledgerLines($account), '<=', $last->ends_on));

        return [
            'starts_on' => $first->starts_on->toDateString(),
            'ends_on' => $last->ends_on->toDateString(),
            'bank' => (float) $last->closing_balance,
            'books' => round($books, 2),
            'difference' => round((float) $last->closing_balance - $books, 2),
            // Entries dated before the first statement should add up to its opening balance.
            'opening' => round((float) $first->opening_balance
                - $sum($dated($this->unmatchedLedgerLines($account), '<', $first->starts_on)), 2),
            'not_in_books' => round((float) $this->unmatchedStatementLines($account)->sum('amount'), 2),
            'not_on_statement' => round($sum($dated($dated($this->unmatchedLedgerLines($account), '>=', $first->starts_on), '<=', $last->ends_on)), 2),
            // Matched, but dated after the statement ends, for example a payment recorded a week late.
            'booked_later' => round($sum($dated($this->ledgerLines($account)->whereNotNull('bank_match_id'), '>', $last->ends_on)), 2),
        ];
    }

    // ── Queries and helpers ───────────────────────────────────────────────────

    public function statements(ChartOfAccount $account): Builder
    {
        return BankStatement::where('account_id', $account->id);
    }

    public function unmatchedStatementLines(ChartOfAccount $account): Builder
    {
        return BankStatementLine::forAccount($account)->whereNull('bank_match_id');
    }

    public function unmatchedLedgerLines(ChartOfAccount $account): Builder
    {
        return $this->ledgerLines($account)->whereNull('bank_match_id');
    }

    private function ledgerLines(ChartOfAccount $account): Builder
    {
        return JournalEntryLine::where('account_id', $account->id)
            ->whereHas('journalEntry', fn (Builder $entry) => $entry->where('status', 'posted'));
    }

    /** Whole cents, so that totals compare exactly. Converted currency amounts carry four decimals. */
    private static function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function signedCents(BankStatementLine|JournalEntryLine $line): int
    {
        return $line instanceof JournalEntryLine && $line->isCredit() ? -self::cents($line->amount) : self::cents($line->amount);
    }

    private static function total(Collection $lines): int
    {
        return $lines->sum(fn ($line) => self::signedCents($line));
    }

    /** Bank lines in a closed month or year are booked today instead. */
    private function openDate(CarbonInterface $date): Carbon
    {
        return Carbon::parse(AccountingPeriod::isDateClosed($date) ? today() : $date);
    }

    private function orRefuse(callable $change): JournalEntry
    {
        try {
            return $change();
        } catch (LedgerException|\PDOException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw new LedgerException($e->getMessage(), previous: $e);
        }
    }
}
