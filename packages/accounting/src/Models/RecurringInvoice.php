<?php

namespace Sledeci\Accounting\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a client pays for again and again, such as a domain with yearly hosting. */
class RecurringInvoice extends Model
{
    public const FREQUENCIES = [1 => 'Every month', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year', 24 => 'Every 2 years'];

    protected $fillable = ['client_id', 'created_by', 'name', 'lines', 'currency', 'tax_rate', 'notes', 'months', 'starts_on', 'renews_on', 'ended_at'];

    protected $casts = [
        'lines' => 'array',
        'tax_rate' => 'float',
        'months' => 'integer',
        'starts_on' => 'date',
        'renews_on' => 'date',
        'ended_at' => 'datetime',
    ];

    /** The first expiry date on or after $date. Counted from the start, so the 31st does not drift to the 28th. */
    public function expiryFrom(CarbonInterface $date): CarbonInterface
    {
        $periods = 1;
        while (($expiry = $this->starts_on->addMonthsNoOverflow($periods * $this->months))->lt($date)) {
            $periods++;
        }

        return $expiry;
    }

    /** How long before the expiry date the renewal invoice is made. */
    public function leadDays(): int
    {
        return $this->months === 1 ? 14 : 30;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(config('accounting.client_model'), 'client_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
