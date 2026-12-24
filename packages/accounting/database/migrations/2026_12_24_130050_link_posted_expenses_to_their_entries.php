<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Expenses were never marked as posted, so every "Post Pending" click posted them again.
 * Mark the ones already in the ledger. No journal entry is added, changed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('journal_entries')
            ->where('type', 'expense')->where('status', 'posted')->where('is_reversed', false)->whereNull('deleted_at')
            ->groupBy('source_id')->selectRaw('source_id, MIN(id) as entry_id')->get()
            ->each(fn ($row) => DB::table('expenses')
                ->where('id', $row->source_id)->where('posting_status', 'unposted')
                ->update(['posting_status' => 'posted', 'journal_entry_id' => $row->entry_id]));
    }

    public function down(): void
    {
        // Kept: unmarking them would let them be posted twice.
    }
};
