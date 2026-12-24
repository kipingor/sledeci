<?php

namespace Sledeci\KenyaPayroll\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    protected $fillable = [
        'created_by', 'year', 'month', 'reference', 'status',
        'total_gross', 'total_paye', 'total_nhif', 'total_nssf',
        'total_housing_levy', 'total_net', 'total_employer_nssf',
        'payment_date', 'notes', 'journal_entry_id', 'payment_journal_entry_id',
    ];

    protected $casts = [
        'payment_date'       => 'date',
        'total_gross'        => 'decimal:2',
        'total_paye'         => 'decimal:2',
        'total_nhif'         => 'decimal:2',
        'total_nssf'         => 'decimal:2',
        'total_housing_levy' => 'decimal:2',
        'total_net'          => 'decimal:2',
        'total_employer_nssf'=> 'decimal:2',
    ];

    public function creator(): BelongsTo { return $this->belongsTo(config('kenya-payroll.user_model'), 'created_by'); }
    public function payslips(): HasMany  { return $this->hasMany(Payslip::class); }

    /** Approved or paid, but not fully in the ledger. */
    public function scopeAwaitingLedger(Builder $query): void
    {
        $query->where('total_gross', '>', 0)->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereIn('status', ['approved', 'paid'])->whereNull('journal_entry_id'))
            ->orWhere(fn (Builder $q) => $q->where('status', 'paid')->whereNull('payment_journal_entry_id')));
    }

    public function periodLabel(): string
    {
        return date('F Y', mktime(0, 0, 0, $this->month, 1, $this->year));
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    /** Payslips may be (re)computed until the run is approved — e.g. after fixing a salary. */
    public function canCompute(): bool
    {
        return in_array($this->status, ['draft', 'processing'], true);
    }
}
