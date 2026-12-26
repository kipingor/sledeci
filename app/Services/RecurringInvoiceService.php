<?php

namespace App\Services;

use App\Models\CompanySetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\RecurringInvoice;
use Sledeci\Accounting\Services\Forex\ForexService;

/** Makes the invoices for recurring services. Always as drafts: InvoiceChaser drafts the message, a person sends it. */
class RecurringInvoiceService
{
    public function __construct(private ForexService $forex) {}

    /** @param string|null $firstDue due date of an invoice for the period running now; null when that is already billed */
    public function start(array $data, ?string $firstDue): ?Invoice
    {
        return DB::transaction(function () use ($data, $firstDue) {
            $recurring = new RecurringInvoice($data);
            $recurring->renews_on = $recurring->expiryFrom(today()->max($recurring->starts_on));
            $recurring->save();
            ActivityService::log('created', $recurring, [], $data);

            $first = $firstDue ? $this->invoice($recurring, $this->periodStart($recurring), $recurring->renews_on, today()->parse($firstDue)) : null;
            $this->renew($recurring);

            return $first;
        });
    }

    /** Daily: a renewal invoice for everything that expires within its lead time. */
    public function renewDue(): int
    {
        return RecurringInvoice::whereNull('ended_at')->whereDate('renews_on', '<=', today()->addDays(30))->pluck('id')
            // One bad record must not hold back the others.
            ->sum(fn (int $id) => rescue(fn () => DB::transaction(
                fn () => $this->renew(RecurringInvoice::lockForUpdate()->findOrFail($id))
            ), 0));
    }

    /** A new price or wording also goes into renewal invoices that have not been sent yet. */
    public function change(RecurringInvoice $recurring, array $data): void
    {
        DB::transaction(function () use ($recurring, $data) {
            $old = $recurring->only(array_keys($data));
            $recurring->update($data);
            $this->unsent($recurring)->each(function (Invoice $invoice) use ($recurring) {
                $start = $invoice->expires_on;
                $invoice->update($this->content($recurring, $start, $recurring->expiryFrom($start->addDay())));
                $this->stamp($invoice);
            });
            ActivityService::log('updated', $recurring, $old, $data);
        });
    }

    /** @return string[] numbers of renewal invoices the client already has and that are still open */
    public function end(RecurringInvoice $recurring): array
    {
        return DB::transaction(function () use ($recurring) {
            $recurring->update(['ended_at' => now()]);
            $this->unsent($recurring)->each->delete();
            ActivityService::log('ended', $recurring);

            return $recurring->invoices()->whereNotNull('expires_on')->whereIn('status', ['issued', 'overdue'])->pluck('number')->all();
        });
    }

    private function renew(RecurringInvoice $recurring): int
    {
        $made = 0;
        while (! $recurring->ended_at && $recurring->renews_on->lte(today()->addDays($recurring->leadDays()))) {
            $expiry = $recurring->renews_on;
            $next = $recurring->expiryFrom($expiry->addDay());
            $invoice = $this->invoice($recurring, $expiry, $next, $expiry, $expiry);
            ActivityService::log('renewal_invoice_created', $invoice, [], ['recurring_invoice_id' => $recurring->id]);
            $recurring->update(['renews_on' => $next]);
            $made++;
        }

        return $made;
    }

    private function invoice(RecurringInvoice $recurring, CarbonInterface $from, CarbonInterface $until, CarbonInterface $due, ?CarbonInterface $expires = null): Invoice
    {
        $invoice = Invoice::create($this->content($recurring, $from, $until) + [
            'client_id' => $recurring->client_id,
            'recurring_invoice_id' => $recurring->id,
            'expires_on' => $expires,
            'issue_date' => today(),
            'due_date' => $due,
            'status' => 'draft',
        ]);
        $this->stamp($invoice);

        return $invoice;
    }

    private function content(RecurringInvoice $recurring, CarbonInterface $from, CarbonInterface $until): array
    {
        $lines = array_map(fn (array $line) => [
            'description' => $line['description'],
            'quantity' => 1,
            'unit_price' => (float) $line['unit_price'],
            'amount' => round((float) $line['unit_price'], 2),
        ], $recurring->lines);
        $subtotal = array_sum(array_column($lines, 'amount'));
        $tax = round($subtotal * CompanySetting::current()->vatRate($recurring->tax_rate) / 100, 2);
        $period = "{$recurring->name}, {$from->format('j F Y')} to {$until->subDay()->format('j F Y')}.";

        return [
            'currency' => $recurring->currency,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $subtotal + $tax,
            'notes' => trim($period.' '.$recurring->notes),
        ];
    }

    private function stamp(Invoice $invoice): void
    {
        $functional = config('company.functional_currency', 'KES');
        if ($invoice->currency !== $functional) {
            rescue(fn () => $this->forex->stampInvoice($invoice, $functional));
        }
    }

    private function periodStart(RecurringInvoice $recurring): CarbonInterface
    {
        $start = $recurring->starts_on;
        for ($n = 1; ($next = $recurring->starts_on->addMonthsNoOverflow($n * $recurring->months))->lt($recurring->renews_on); $n++) {
            $start = $next;
        }

        return $start;
    }

    private function unsent(RecurringInvoice $recurring)
    {
        return $recurring->invoices()->whereNotNull('expires_on')->where('status', 'draft')->get();
    }
}
