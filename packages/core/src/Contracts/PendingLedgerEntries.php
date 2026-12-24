<?php

namespace Sledeci\Core\Contracts;

/**
 * Records in another package that belong in the ledger but are not there yet.
 * Implemented by payroll; the accounting "Post Pending" button uses it.
 */
interface PendingLedgerEntries
{
    public function pendingCount(): int;

    /** @return array{posted: int, errors: list<string>} */
    public function postPending(): array;
}
