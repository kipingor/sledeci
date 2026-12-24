<?php

namespace Sledeci\Accounting\Services;

use App\Models\CompanySetting;
use App\Models\PosSale;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Sledeci\Accounting\Models\ChartOfAccount;
use Sledeci\Accounting\Models\ExchangeRate;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;

/**
 * Worksheets for the Kenyan monthly VAT return and the yearly company income tax return.
 *
 * They only add up what is in Sledeci plus figures the person types in. Nothing is saved, filed or sent.
 * Rates and dates checked against kra.go.ke in December 2026.
 *
 * shortcut: typed-in figures live in the page address only, store them once people need to reopen a filed return.
 */
class TaxReturnService
{
    public const VAT_FIELDS = ['other_input', 'blocked_input', 'credit_forward', 'withheld'];

    public const INCOME_TAX_FIELDS = ['disallowed', 'missing_income', 'capital_allowances', 'untaxed_income', 'losses', 'instalments', 'withheld'];

    private const GENERAL_VAT_RATE = 16.0;

    /** Resident limited companies. */
    private const COMPANY_TAX_RATE = 30;

    public function __construct(private readonly FinancialStatementService $statements) {}

    /** @param  array<string, mixed>  $entered  figures typed in, by VAT_FIELDS key */
    public function vat(Carbon $month, array $entered = []): array
    {
        $entered = $this->entered(self::VAT_FIELDS, $entered);
        [$from, $to] = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
        $notes = [];

        $invoices = Invoice::with('client:id,name')
            ->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('issue_date')->orderBy('id')->get();
        $cancelled = $invoices->where('status', 'cancelled')->where('tax', '>', 0)->count();
        $expenses = Expense::where('vat', '>', 0)
            ->whereBetween('incurred_at', [$from->toDateString(), $to->toDateString()])
            ->orderBy('incurred_at')->orderBy('id')->get();

        $sales = $invoices->whereNotIn('status', ['draft', 'cancelled'])->map(fn (Invoice $i) => $this->row(
            $i->issue_date, $i->number, $i->buyer_name ?: $i->client?->name, (float) $i->subtotal, (float) $i->tax, $i->currency,
            $i->isPosted() ? (float) $i->exchange_rate : null, $i->buyer_kra_pin,
        ))->concat($this->posSales($from, $to));

        $purchases = $expenses->map(fn (Expense $e) => $this->row(
            $e->incurred_at, $e->description, $e->vendor, (float) $e->amount - (float) $e->vat, (float) $e->vat, $e->currency,
        ));

        $unconverted = $sales->concat($purchases)->whereNull('net')->count();
        $sales = $sales->whereNotNull('net')->values();
        $purchases = $purchases->whereNotNull('net')->values();

        $lines = [];
        $byRate = $sales->where('vat', '>', 0)->groupBy(fn ($row) => (string) $this->rate($row))->sortKeysDesc();
        foreach ($byRate as $rate => $rows) {
            $lines[] = $this->line("Sales at {$rate}%", $rows->sum('vat'), value: $rows->sum('net'));
        }
        $untaxed = $sales->where('vat', '<=', 0);
        $lines[] = $this->line('Sales with no VAT', 0, value: $untaxed->sum('net'), hint: 'Zero-rated and exempt sales together. The return asks for them separately.');

        $output = $sales->sum('vat');
        $claimable = $purchases->sum('vat') + $entered['other_input'] - $entered['blocked_input'];
        $due = $output - $claimable;
        $net = round($due - $entered['credit_forward'] - $entered['withheld'], 2);

        array_push($lines,
            $this->line('VAT on sales', $output, total: true),
            $this->line('Expenses with VAT', $purchases->sum('vat'), value: $purchases->sum('net')),
            $this->input('other_input', 'Add other VAT on purchases', $entered, 'Stock, imports, and invoices from the last six months you have not claimed yet.'),
            $this->input('blocked_input', 'Less VAT you can’t claim', $entered, 'The part that belongs to exempt sales, and anything else not allowed.'),
            $this->line('VAT you can claim', $claimable, total: true),
            $this->line('VAT for the month', $due, total: true),
            $this->input('credit_forward', 'Less credit from last month', $entered, 'From your previous return.'),
            $this->input('withheld', 'Less VAT withheld by customers', $entered, 'From your withholding VAT certificates.'),
            $this->line($net < 0 ? 'Credit to carry forward' : 'VAT to pay', abs($net), total: true),
        );

        if (! CompanySetting::current()->vat_registered) {
            $notes[] = 'Your company is not marked as VAT registered in Company settings, so it normally has no VAT return to file.'
                .($output > 0 ? ' But invoices in this month charged VAT, so ask your accountant what to do about it.' : '');
        }
        if ($to->isFuture()) {
            $notes[] = 'This month has not ended yet, so the figures will change.';
        }
        if ($unconverted) {
            $notes[] = "{$unconverted} foreign currency records are left out because there is no exchange rate for their date. Add one under Accounting, Exchange rates.";
        }
        if ($byRate->keys()->contains(fn ($rate) => (float) $rate !== self::GENERAL_VAT_RATE)) {
            $notes[] = 'Some sales were charged VAT at a rate other than 16%. Check those invoices before you file.';
        }
        if ($untaxed->sum('net') > 0) {
            $notes[] = 'Sledeci does not record whether a sale without VAT is zero-rated or exempt. Split that line yourself.';
        }
        if ($cancelled) {
            $notes[] = "{$cancelled} cancelled invoices with VAT are left out. If you already filed them, they need a credit note instead.";
        }
        $notes[] = 'Purchase orders are not counted, because they are not supplier invoices. Add their VAT once you have the invoice.';

        return [
            'lines' => $lines,
            'notes' => $notes,
            'dates' => [['label' => 'File and pay by', 'date' => $from->copy()->addMonth()->day(20)->toDateString()]],
            'lists' => [['title' => 'Sales', 'rows' => $sales], ['title' => 'Expenses with VAT', 'rows' => $purchases]],
        ];
    }

    /** @param  array<string, mixed>  $entered  figures typed in, by INCOME_TAX_FIELDS key */
    public function incomeTax(Carbon $start, Carbon $end, array $entered, int $notInLedger): array
    {
        $entered = $this->entered(self::INCOME_TAX_FIELDS, $entered);
        $books = $this->statements->profitAndLoss($start, $end);
        $depreciation = collect([...$books['cogs'], ...$books['operating_expenses'], ...$books['other_expense']])
            ->whereIn('code', ChartOfAccount::where('sub_type', 'depreciation_expense')->pluck('code'))
            ->sum('balance');

        $adjusted = round($books['profit_before_tax'] + $depreciation + $entered['disallowed'] + $entered['missing_income']
            - $entered['capital_allowances'] - $entered['untaxed_income'], 2);
        $taxable = max(0, $adjusted - $entered['losses']);
        $tax = round($taxable * self::COMPANY_TAX_RATE / 100, 2);
        $net = round($tax - $entered['instalments'] - $entered['withheld'], 2);

        $lines = [
            $this->line('Profit before tax in the books', $books['profit_before_tax'], total: true),
            $this->line('Add depreciation and amortisation', $depreciation, hint: 'Not allowed for tax. Capital allowances replace it.'),
            $this->input('disallowed', 'Add other costs not allowed for tax', $entered, 'For example fines, private costs, and donations that don’t qualify.'),
            $this->input('missing_income', 'Add income missing from the books', $entered, 'For example point of sale takings, less what the goods cost you.'),
            $this->input('capital_allowances', 'Less capital allowances', $entered, 'For equipment, vehicles and buildings. Your accountant works this out.'),
            $this->input('untaxed_income', 'Less income taxed elsewhere or exempt', $entered),
            $this->line($adjusted < 0 ? 'Loss for tax' : 'Profit for tax', $adjusted, total: true),
            $this->input('losses', 'Less losses from earlier years', $entered, 'Losses normally expire after five years.'),
            $this->line('Taxable income', $taxable, total: true),
            $this->line('Tax at '.self::COMPANY_TAX_RATE.'%', $tax, total: true),
            $this->input('instalments', 'Less instalment and advance tax paid', $entered),
            $this->input('withheld', 'Less tax withheld by customers', $entered, 'From your withholding tax certificates. Leave out withheld VAT.'),
            $this->line($net < 0 ? 'Tax overpaid' : 'Tax to pay', abs($net), total: true),
        ];

        $notes = ['This is for a resident limited company. A sole trader, partnership or non-resident company is taxed differently.'];
        if ($end->copy()->endOfDay()->isFuture()) {
            $notes[] = 'This year has not ended yet, so the figures will change.';
        }
        if ($notInLedger) {
            $notes[] = "{$notInLedger} records dated up to the end of this year are not in the ledger, so they are missing here. Post them on the Journal entries page first.";
        }
        $pos = $this->posQuery($start, $end)->selectRaw('currency, SUM(subtotal - discount) as net')->groupBy('currency')->pluck('net', 'currency')->filter(fn ($net) => $net > 0);
        if ($pos->isNotEmpty()) {
            $notes[] = 'Point of sale takings of '.$pos->map(fn ($net, $currency) => $currency.' '.number_format((float) $net, 2))->implode(' and ')
                .' before VAT are not posted to the ledger by Sledeci. Unless you entered them by hand, add them above.';
        }

        return [
            'lines' => $lines,
            'notes' => $notes,
            'dates' => [
                ['label' => 'Pay the balance by', 'date' => $end->copy()->startOfMonth()->addMonths(4)->endOfMonth()->toDateString()],
                ['label' => 'File by', 'date' => $end->copy()->startOfMonth()->addMonths(6)->endOfMonth()->toDateString()],
            ],
            'lists' => [],
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** Completed counter sales. Their only date is a UTC timestamp, so use Kenyan midnight. */
    private function posQuery(Carbon $from, Carbon $to): Builder
    {
        return PosSale::where('status', 'completed')
            ->where('created_at', '>=', $from->copy()->startOfDay()->shiftTimezone('Africa/Nairobi')->utc())
            ->where('created_at', '<', $to->copy()->startOfDay()->addDay()->shiftTimezone('Africa/Nairobi')->utc());
    }

    /** One row per VAT rate and currency: the return takes sales to unregistered customers as a lump sum. */
    private function posSales(Carbon $from, Carbon $to): Collection
    {
        return $this->posQuery($from, $to)->get()
            ->groupBy(fn (PosSale $s) => $s->currency.'|'.$this->rate(['net' => (float) $s->subtotal - (float) $s->discount, 'vat' => (float) $s->tax]))
            ->map(fn (Collection $group) => $this->row(
                $to, "Point of sale, {$group->count()} receipts", null,
                $group->sum('subtotal') - $group->sum('discount'), $group->sum('tax'), $group->first()->currency,
            ))->values();
    }

    /** @return array{date: string, reference: ?string, name: ?string, pin: ?string, net: ?float, vat: ?float} amounts in the books' currency; null without an exchange rate */
    private function row(CarbonInterface $date, ?string $reference, ?string $name, float $net, float $vat, ?string $currency, ?float $postedRate = null, ?string $pin = null): array
    {
        $own = config('accounting.functional_currency', 'KES');
        $rate = $postedRate ?: ExchangeRate::getRate($currency ?: $own, $own, Carbon::parse($date));

        return [
            'date' => $date->toDateString(),
            'reference' => $reference,
            'name' => $name,
            'pin' => $pin,
            'net' => $rate ? round($net * $rate, 2) : null,
            'vat' => $rate ? round($vat * $rate, 2) : null,
        ];
    }

    /** To the nearest half percent, because VAT on small amounts is rounded to the cent. */
    private function rate(array $row): float
    {
        return $row['net'] > 0 ? round($row['vat'] / $row['net'] * 200) / 2 : 0.0;
    }

    /** @return array<string, float> */
    private function entered(array $fields, array $values): array
    {
        return array_map('floatval', array_replace(array_fill_keys($fields, 0), array_intersect_key($values, array_flip($fields))));
    }

    private function line(string $label, float $amount, ?float $value = null, ?string $hint = null, bool $total = false, ?string $field = null): array
    {
        return ['label' => $label, 'amount' => round($amount, 2), 'value' => $value === null ? null : round($value, 2), 'hint' => $hint, 'total' => $total, 'field' => $field];
    }

    private function input(string $field, string $label, array $entered, ?string $hint = null): array
    {
        return $this->line($label, $entered[$field], hint: $hint, field: $field);
    }
}
