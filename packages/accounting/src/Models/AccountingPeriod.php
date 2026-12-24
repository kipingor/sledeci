<?php
namespace Sledeci\Accounting\Models;
use App\Models\CompanySetting;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// ─────────────────────────────────────────────────────────────────────────────
// AccountingPeriod
// ─────────────────────────────────────────────────────────────────────────────
class AccountingPeriod extends Model
{
    protected $fillable = [
        'name', 'type', 'fiscal_year', 'period_number',
        'starts_on', 'ends_on', 'status',
        'closed_at', 'closed_by', 'is_adjustment_period',
    ];
    protected $casts = [
        'starts_on'            => 'date',
        'ends_on'              => 'date',
        'closed_at'            => 'datetime',
        'is_adjustment_period' => 'boolean',
    ];
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class, 'period_id');
    }
    public function isOpen(): bool   { return $this->status === 'open'; }
    public function isClosed(): bool { return in_array($this->status, ['closed', 'locked']); }
    public function isLocked(): bool { return $this->status === 'locked'; }

    /** Get or create the period for a given date. */
    public static function forDate(CarbonInterface $date): ?self
    {
        return static::where('starts_on', '<=', $date->toDateString())
            ->where('ends_on', '>=', $date->toDateString())
            ->where('type', 'month')
            ->first();
    }

    /** The last year that was closed. A row of type "year" exists only while that year is closed. */
    public static function lastClosedYear(): ?self
    {
        return static::where('type', 'year')->where('status', 'closed')->orderByDesc('ends_on')->first();
    }

    /** No entry may be dated in a closed month, or in or before a closed year. */
    public static function isDateClosed(CarbonInterface $date): bool
    {
        return static::forDate($date)?->isClosed()
            || static::lastClosedYear()?->ends_on->gte($date->copy()->startOfDay());
    }

    /** Create the monthly periods of the financial year that contains the date, named after the year it ends in. */
    public static function createFiscalYear(CarbonInterface $date): void
    {
        $first = CompanySetting::current()->fiscalYearStart($date);
        $year = $first->copy()->addMonths(11)->year;

        for ($m = 0; $m < 12; $m++) {
            $start = $first->copy()->addMonths($m);
            if (static::forDate($start)) {
                continue;
            }

            // Months made before the year start was changed may hold this number.
            $number = $m + 1;
            while (static::where(['fiscal_year' => $year, 'period_number' => $number, 'type' => 'month'])
                ->whereDate('starts_on', '!=', $start)->exists()) {
                $number += 12;
            }

            static::firstOrCreate(
                ['fiscal_year' => $year, 'period_number' => $number, 'type' => 'month'],
                [
                    'name'       => $start->format('M Y'),
                    'starts_on'  => $start,
                    'ends_on'    => $start->copy()->endOfMonth(),
                    'status'     => 'open',
                ]
            );
        }
    }
}
