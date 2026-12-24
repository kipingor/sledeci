<?php

namespace Sledeci\Core\Contracts;

/**
 * Records in another package that belong in the ledger but are not there yet.
 * Implemented by payroll; the accounting "Post Pending" button uses it.
 */
interface PendingLedgerEntries
{
    /** All of them, or only those that belong in months up to the given date. */
    public function pendingCount(?\DateTimeInterface $upTo = null): int;

    /** @return array{posted: int, errors: list<string>} */
    public function postPending(): array;
}
