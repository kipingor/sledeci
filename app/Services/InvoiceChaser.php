<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MessageLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Sledeci\Accounting\Models\Invoice;

/**
 * The invoice chaser: which late invoices are due a reminder today, and what it should say.
 * Drafts are worked out from the invoice each time, so they are never out of date after a payment.
 * It never sends anything itself; a person presses Send on each one.
 */
class InvoiceChaser
{
    /** Days late at which each step starts, and its tone. Each step asks for one reminder. */
    public const STEPS = [1 => 'Friendly', 8 => 'Asks for a date', 22 => 'Firm', 45 => 'Final'];

    /** Never two reminders closer together than this, even when a new step starts. */
    private const REST_DAYS = 3;

    public function __construct(private MessagingService $messaging) {}

    /** @return Collection<int, array> longest overdue first */
    public function waiting(): Collection
    {
        $invoices = Invoice::with('client:id,name,email,phone')->withSum('payments', 'amount')
            ->whereIn('status', ['issued', 'overdue'])->whereDate('due_date', '<', today())
            ->orderBy('due_date')->get();
        $sent = $this->lastSent($invoices->modelKeys());
        $skipped = AuditLog::where('auditable_type', Invoice::class)->whereIn('auditable_id', $invoices->modelKeys())
            ->where('event', 'reminder_skipped')->groupBy('auditable_id')
            ->selectRaw('auditable_id, MAX(created_at) as at')->pluck('at', 'auditable_id');

        return $invoices
            ->filter(fn (Invoice $invoice) => $this->owed($invoice) > 0
                && $this->isDue($invoice, $sent[$invoice->id] ?? null, $skipped[$invoice->id] ?? null))
            ->map(fn (Invoice $invoice) => $this->draft($invoice, $sent[$invoice->id] ?? null))
            ->values();
    }

    public function isWaiting(Invoice $invoice): bool
    {
        return $this->waiting()->contains('id', $invoice->id);
    }

    private function isDue(Invoice $invoice, ?string $sent, ?string $skipped): bool
    {
        $stepStarted = today()->parse($invoice->due_date->format('Y-m-d'))->addDays($this->step($invoice));

        return ! ($sent && (Carbon::parse($sent)->gte($stepStarted) || Carbon::parse($sent)->gt(now()->subDays(self::REST_DAYS))))
            && ! ($skipped && Carbon::parse($skipped)->gte($stepStarted));
    }

    private function draft(Invoice $invoice, ?string $sent): array
    {
        $step = $this->step($invoice);
        $next = collect(self::STEPS)->keys()->first(fn (int $day) => $day > $step);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'client' => $invoice->client?->name ?: $invoice->buyer_name ?: 'Unknown client',
            'client_id' => $invoice->client_id,
            'owed' => $this->owed($invoice),
            'currency' => $invoice->currency,
            'days_late' => $this->daysLate($invoice),
            'tone' => self::STEPS[$step],
            'text' => $this->text($invoice, $step),
            'route' => $this->messaging->reminderRoute($invoice),
            'last_sent' => $sent ? Carbon::parse($sent)->toDateString() : null,
            'next_on' => $next ? today()->parse($invoice->due_date->format('Y-m-d'))->addDays($next)->toDateString() : null,
        ];
    }

    /** Only facts from the invoice. No threats, fees or deadlines the owner has not agreed to. */
    private function text(Invoice $invoice, int $step): string
    {
        $money = number_format($this->owed($invoice), 2).' '.$invoice->currency;
        $due = $invoice->due_date->format('j F Y');
        $days = $this->daysLate($invoice);

        return match ($step) {
            1 => "This is a friendly reminder that {$money} on invoice {$invoice->number} was due on {$due}. If you have already paid, please send us the payment reference so we can update our records.",
            8 => "Invoice {$invoice->number} was due on {$due} and {$money} is still unpaid. Please let us know which day we can expect the payment. If something on the invoice is not right, tell us and we will sort it out.",
            22 => "Invoice {$invoice->number} is now {$days} days late and we have not received {$money}. Please pay this week, or reply with a payment date we can both agree on.",
            default => "Invoice {$invoice->number} is now {$days} days late and {$money} is still unpaid. Please pay now, or call us so that we can agree on how to settle it.",
        };
    }

    private function step(Invoice $invoice): int
    {
        return collect(self::STEPS)->keys()->last(fn (int $day) => $day <= $this->daysLate($invoice));
    }

    private function daysLate(Invoice $invoice): int
    {
        return (int) today()->parse($invoice->due_date->format('Y-m-d'))->diffInDays(today());
    }

    private function owed(Invoice $invoice): float
    {
        return round((float) $invoice->total - (float) $invoice->payments_sum_amount, 2);
    }

    /** @return Collection<int, string> */
    private function lastSent(array $ids): Collection
    {
        return MessageLog::where('messageable_type', Invoice::class)->whereIn('messageable_id', $ids)
            ->where('template', 'payment_reminder')->whereNot('status', 'failed')
            ->groupBy('messageable_id')->selectRaw('messageable_id, MAX(created_at) as at')->pluck('at', 'messageable_id');
    }
}
