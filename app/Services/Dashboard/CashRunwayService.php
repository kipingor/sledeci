<?php

namespace App\Services\Dashboard;

use App\Http\Middleware\EnforceModuleAccess;
use App\Models\MessageLog;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\MessagingService;
use Illuminate\Support\Collection;
use Sledeci\Accounting\Models\Expense;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\JournalEntryLine;
use Sledeci\Accounting\Models\Payment;
use Sledeci\Accounting\Services\Forex\ForexService;
use Sledeci\KenyaPayroll\Models\PayrollRun;

/**
 * The money timeline on the dashboard: today's balance, every unpaid invoice and every known bill
 * in the next 60 days. It only gathers the facts; resources/js/lib/cash-runway.ts does the projection,
 * so the page can redraw while the user moves a payment.
 */
class CashRunwayService
{
    public const DAYS = 60;

    /** Purchase orders committed to a supplier but not yet fully delivered (same set as CashFlowForecastService). */
    private const OPEN_PO_STATUSES = ['sent', 'confirmed', 'partially_delivered'];

    private string $currency;

    private int $unconverted = 0;

    public function __construct(private ForexService $forex, private MessagingService $messaging)
    {
        $this->currency = config('company.functional_currency', 'KES');
    }

    /** Only for people who may open invoices; everyone else keeps the plain briefing. */
    public static function visibleTo(User $user): bool
    {
        return EnforceModuleAccess::navigationAccess($user)['invoices'] ?? false;
    }

    public function forUser(User $user): array
    {
        $this->unconverted = 0;
        $access = EnforceModuleAccess::navigationAccess($user);
        $roles = array_intersect($user->getRoleNames()->all(), config('access.modules.invoices'));

        return [
            'currency' => $this->currency,
            'today' => today()->toDateString(),
            'days' => self::DAYS,
            'balance' => $this->balance(),
            'unposted' => Payment::awaitingLedger()->exists() || Expense::readyForLedger()->exists(),
            'invoices' => $this->invoices(),
            'bills' => $this->purchaseOrders()
                ->concat($access['payroll'] ? $this->payroll() : [])
                ->values()->all(),
            'payroll_included' => $access['payroll'],
            'monthly_spending' => $this->monthlySpending(),
            'can_act' => $access['@admin'] || array_diff($roles, config('access.read_only_roles')) !== [],
            'unconverted' => $this->unconverted,
        ];
    }

    /** Cash and bank accounts in the ledger, or null when nothing has been posted to them yet. */
    private function balance(): ?float
    {
        $row = JournalEntryLine::query()
            ->whereHas('journalEntry', fn ($q) => $q->where('status', 'posted')->whereDate('entry_date', '<=', today()))
            ->whereHas('account', fn ($q) => $q->where('is_bank_account', true)->orWhere('is_cash_account', true))
            ->selectRaw("COUNT(*) as n, SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END) as total")
            ->toBase()->first();

        return $row->n > 0 ? round((float) $row->total, 2) : null;
    }

    private function invoices(): array
    {
        $invoices = Invoice::with('client:id,name,email,phone')
            ->withSum('payments', 'amount')
            ->whereIn('status', ['issued', 'overdue'])
            ->whereDate('due_date', '<=', today()->addDays(self::DAYS))
            ->orderBy('due_date')->get();

        $reminded = MessageLog::where('messageable_type', Invoice::class)
            ->whereIn('messageable_id', $invoices->modelKeys())
            ->where('template', 'payment_reminder')->whereNot('status', 'failed')
            ->groupBy('messageable_id')->selectRaw('messageable_id, MAX(created_at) as at')->pluck('at', 'messageable_id');

        return $invoices->map(function (Invoice $invoice) use ($reminded) {
            $amount = $this->convert((float) $invoice->total - (float) $invoice->payments_sum_amount, $invoice->currency);

            return $amount === null || $amount <= 0 ? null : [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'client' => $invoice->client?->name ?: $invoice->buyer_name ?: $invoice->number,
                'amount' => $amount,
                'day' => $this->day($invoice->due_date),
                'href' => route('web.invoices.show', $invoice, false),
                'reminder' => $this->messaging->reminderRoute($invoice),
                'reminded_at' => isset($reminded[$invoice->id]) ? substr($reminded[$invoice->id], 0, 10) : null,
            ];
        })->filter()->values()->all();
    }

    private function purchaseOrders(): Collection
    {
        return PurchaseOrder::with('supplier:id,name')->whereIn('status', self::OPEN_PO_STATUSES)
            ->whereDate('expected_delivery_date', '<=', today()->addDays(self::DAYS))->get()
            ->map(fn (PurchaseOrder $po) => [
                'id' => "po-{$po->id}",
                'label' => $po->supplier?->name ?: $po->number,
                'detail' => "Purchase order {$po->number}",
                'amount' => $this->convert((float) $po->total, $po->currency ?: $this->currency),
                'day' => max(0, $this->day($po->expected_delivery_date)),
                'href' => route('web.purchase-orders.show', $po, false),
            ])->filter(fn ($bill) => $bill['amount'] > 0)->toBase();
    }

    /** Approved but unpaid salaries. Runs with no pay date are expected at the end of their month. */
    private function payroll(): Collection
    {
        return PayrollRun::where('status', 'approved')->where('total_net', '>', 0)->get()
            ->map(fn (PayrollRun $run) => [
                'id' => "pay-{$run->id}",
                'label' => 'Salaries',
                'detail' => "{$run->periodLabel()} payroll",
                'amount' => (float) $run->total_net,
                'day' => max(0, $this->day($run->payment_date ?? today()->setDate($run->year, $run->month, 1)->endOfMonth())),
                'href' => route('web.payroll.run', $run, false),
            ])->filter(fn ($bill) => $bill['day'] <= self::DAYS)->toBase();
    }

    /** Average expenses per 30 days over the last 90, or since the first one when the records are younger. */
    private function monthlySpending(): float
    {
        $expenses = Expense::whereDate('incurred_at', '>', today()->subDays(90))->whereDate('incurred_at', '<=', today())
            ->selectRaw('currency, SUM(amount) as total, MIN(incurred_at) as first')->groupBy('currency')->toBase()->get();
        if ($expenses->isEmpty()) {
            return 0;
        }
        $days = max(30, 1 - $this->day(today()->parse($expenses->min('first'))));

        return round($expenses->sum(fn ($row) => $this->convert((float) $row->total, $row->currency ?: $this->currency) ?? 0) / $days * 30, 2);
    }

    /** Whole days from today; negative is in the past. */
    private function day(\DateTimeInterface $date): int
    {
        return (int) today()->diffInDays(today()->parse($date->format('Y-m-d')));
    }

    /** Null when there is no exchange rate: a wrong amount is worse than a missing one. */
    private function convert(float $amount, string $currency): ?float
    {
        if (strtoupper($currency) === $this->currency) {
            return round($amount, 2);
        }
        $rate = $this->forex->rate($currency, $this->currency);
        if ($rate <= 0 || $rate === 1.0) { // ForexService answers 1 when it knows no rate
            $this->unconverted++;

            return null;
        }

        return round($amount * $rate, 2);
    }
}
