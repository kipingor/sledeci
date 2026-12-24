<?php

namespace Sledeci\Accounting\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One transaction as the bank reported it. Money in is positive, money out is negative. */
class BankStatementLine extends Model
{
    protected $fillable = ['bank_statement_id', 'bank_match_id', 'date', 'description', 'reference', 'amount'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function scopeForAccount(Builder $query, ChartOfAccount $account): void
    {
        $query->whereIn('bank_statement_id', BankStatement::where('account_id', $account->id)->select('id'));
    }
}
