<?php

namespace Sledeci\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Statement lines and ledger lines that are the same money. */
class BankMatch extends Model
{
    protected $fillable = ['account_id', 'journal_entry_id', 'matched_by'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /** The entry posted for the difference, if there was one. */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function statementLines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function ledgerLines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }
}
