<?php

namespace Sledeci\Accounting\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Sledeci\Accounting\Exceptions\LedgerException;
use Sledeci\Accounting\Models\AccountingPeriod;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\JournalEntry;
use Sledeci\Accounting\Models\Payment;
use Sledeci\Core\Contracts\LedgerPoster;

/**
 * Keeps the ledger in step with invoices, payments and expenses without a click.
 *
 * - record():   a new document. Never blocks the caller: if posting fails, the document stays
 *               "unposted" and is listed on the Journal Entries page.
 * - save() / withdraw(): a change to a document already in the ledger. The old entry is reversed,
 *               never edited. If the ledger refuses, the change is refused too, so they can't drift apart.
 *
 * Documents that were waiting before automatic posting existed are left alone; "Post Pending" catches them up.
 */
class LedgerService implements LedgerPoster
{
    private const LEDGER_FIELDS = [
        'subtotal', 'tax', 'total', 'amount', 'vat', 'currency', 'issue_date', 'incurred_at', 'client_id', 'project_id',
    ];

    public function __construct(private readonly PostingEngine $engine) {}

    public function record(Invoice|Payment|Expense $document): void
    {
        DB::afterCommit(fn () => rescue(fn () => retry(
            3,
            fn () => $this->postIfReady($document),
            50,
            // Two entries created at once can pick the same JE reference.
            fn (\Throwable $e) => $e instanceof UniqueConstraintViolationException,
        )));
    }

    /** Save edits, replacing the ledger entry when figures, dates or parties changed. */
    public function save(Invoice|Expense $document): void
    {
        $changed = $document->isDirty(self::LEDGER_FIELDS);
        $wasEmptyExpense = $document instanceof Expense && (float) $document->getOriginal('amount') === 0.0;

        $this->orRefuse(function () use ($document, $changed) {
            $document->save();

            if ($changed && $document->posting_status === 'posted') {
                $this->withdraw($document, 'corrected');
                $date = Carbon::parse($document instanceof Invoice ? $document->issue_date : ($document->incurred_at ?? now()));
                $this->postDocument($document->fresh(), $this->openDate($date));
            }
        });

        // A receipt captured without an amount only becomes an expense once the amount is filled in.
        if ($changed && $wasEmptyExpense) {
            $this->record($document);
        }
    }

    /** Take a document out of the ledger. Dated like the original entry unless a date is given. */
    public function withdraw(Invoice|Expense $document, string $reason, ?CarbonInterface $date = null): void
    {
        if ($document->posting_status !== 'posted' || ! $document->journalEntry) {
            return;
        }

        $this->orRefuse(fn () => $this->engine->reverse(
            $document->journalEntry,
            $reason,
            $date ? Carbon::parse($date) : $this->openDate($document->journalEntry->entry_date),
        ));
    }

    // ── LedgerPoster (payroll and other packages) ─────────────────────────────

    public function post(string $sourceType, int|string $sourceId, array $lines, array $meta = []): int|string
    {
        return $this->engine->postLines($sourceType, $sourceId, $lines, $meta)->id;
    }

    public function reverse(int|string $journalEntryId, string $reason): int|string
    {
        return $this->engine->reverse(JournalEntry::findOrFail($journalEntryId), $reason)->id;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function postIfReady(Invoice|Payment|Expense $document): void
    {
        $document = $document::readyForLedger()->find($document->getKey());
        if (! $document) {
            return;
        }

        $this->postDocument($document);

        // Money taken before the invoice was issued was waiting for it.
        if ($document instanceof Invoice) {
            $document->payments()->readyForLedger()->get()->each(fn (Payment $payment) => $this->record($payment));
        }
    }

    private function postDocument(Invoice|Payment|Expense $document, ?Carbon $date = null): void
    {
        match (true) {
            $document instanceof Invoice => $this->engine->postInvoice($document, $date),
            $document instanceof Payment => $this->engine->postPayment($document),
            $document instanceof Expense => $this->engine->postExpense($document, $date),
        };
    }

    /** Corrections to a closed month or year go into today's. */
    private function openDate(CarbonInterface $date): Carbon
    {
        $date = Carbon::parse($date);

        return AccountingPeriod::isDateClosed($date) ? Carbon::now() : $date;
    }

    private function orRefuse(callable $change): void
    {
        try {
            DB::transaction($change);
        } catch (LedgerException|\PDOException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw new LedgerException('Not saved, because the ledger could not be updated: '.$e->getMessage(), previous: $e);
        }
    }
}
