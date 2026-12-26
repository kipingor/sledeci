<?php

namespace Sledeci\Accounting\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Sledeci\Accounting\Services\LedgerService;

/**
 * Canonical Invoice model for the Accounting package.
 *
 * Related host models (User, Project) are resolved from config/accounting.php
 * so the package does not hard-depend on App\Models.
 */
class Invoice extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        // Core invoice fields
        'project_id',
        'client_id',
        'recurring_invoice_id',
        'expires_on',           // renewal invoices only: the day the service runs out unless this is paid
        'buyer_kra_pin',
        'buyer_name',
        'number',
        'status',
        'currency',
        'issue_date',
        'due_date',
        'sent_at',
        'subtotal',
        'tax',
        'total',
        'lines',
        'notes',

        // Accounting / posting fields
        'journal_entry_id',
        'posting_status',       // 'unposted' | 'posted' | 'reversed'
        'exchange_rate',
        'functional_currency',
        'functional_total',
    ];

    protected $casts = [
        'lines'            => 'array',
        'subtotal'         => 'decimal:2',
        'tax'              => 'decimal:2',
        'total'            => 'decimal:2',
        'functional_total' => 'decimal:4',
        'exchange_rate'    => 'decimal:10',
        'issue_date'       => 'date',
        'due_date'         => 'date',
        'expires_on'       => 'date',
        'sent_at'          => 'datetime',
    ];

    // ── Status helpers ─────────────────────────────────────────────────────────

    public function isOverdue(): bool
    {
        return $this->status !== 'paid'
            && $this->status !== 'cancelled'
            && $this->due_date
            && $this->due_date->isPast();
    }

    /** A renewal that is not paid although its service has run out. */
    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lte(today()) && ! in_array($this->status, ['paid', 'cancelled'], true);
    }

    public function amountPaid(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    public function amountDue(): float
    {
        return max(0, (float) $this->total - $this->amountPaid());
    }

    /** The VAT rate (%) this invoice was actually charged at, whatever the company setting says now. */
    public function vatRate(): float
    {
        return (float) $this->subtotal > 0 ? (float) $this->tax / (float) $this->subtotal * 100 : 0.0;
    }

    public function isPosted(): bool
    {
        return $this->posting_status === 'posted';
    }

    /** Not in the ledger yet, and should be. */
    public function scopeReadyForLedger(Builder $query): void
    {
        $query->where('posting_status', 'unposted')->whereNotIn('status', ['draft', 'cancelled']);
    }

    // ── Auto-generate invoice number ───────────────────────────────────────────

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->number)) {
                $year  = now()->year;
                $count = static::whereYear('created_at', $year)->withTrashed()->count() + 1;
                $invoice->number = sprintf('INV-%d-%04d', $year, $count);
            }
        });

        // Leaving draft (sent, or paid straight away) is what makes an invoice revenue.
        static::updated(function (Invoice $invoice) {
            if ($invoice->wasChanged('status') && $invoice->getOriginal('status') === 'draft') {
                app(LedgerService::class)->record($invoice);
            }
        });
    }

    // ── Relationships ──────────────────────────────────────────────────────────

    public function client(): BelongsTo
    {
        return $this->belongsTo(config('accounting.client_model'), 'client_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(config('accounting.project_model'));
    }

    public function recurring(): BelongsTo
    {
        return $this->belongsTo(RecurringInvoice::class, 'recurring_invoice_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * Factories stay in the host application's database/factories.
     */
    protected static function newFactory(): \Database\Factories\InvoiceFactory
    {
        return \Database\Factories\InvoiceFactory::new();
    }
}
