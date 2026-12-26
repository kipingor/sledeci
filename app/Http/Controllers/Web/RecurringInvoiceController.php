<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceModuleAccess;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\RecurringInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Sledeci\Accounting\Models\Invoice;
use Sledeci\Accounting\Models\RecurringInvoice;
use Sledeci\Accounting\Services\Forex\ForexService;

/** Recurring services and their expiry dates. Access follows the "invoices" module. */
class RecurringInvoiceController extends Controller
{
    public function __construct(private RecurringInvoiceService $service) {}

    public function index(Request $request): Response
    {
        $company = CompanySetting::current();
        $rows = RecurringInvoice::with(['client:id,name', 'invoices' => fn ($q) => $q->withTrashed()->whereNotNull('expires_on')->orderBy('expires_on')])
            ->get()->map(fn (RecurringInvoice $r) => $this->row($r, $company));

        return Inertia::render('invoices/recurring', [
            'recurring' => $rows->sortBy([['stopped', 'asc'], ['expires_on', 'asc']])->values(),
            'clients' => User::orderBy('name')->get(['id', 'name']),
            'currencies' => array_keys(ForexService::AFRICAN_CURRENCIES),
            'frequencies' => RecurringInvoice::FREQUENCIES,
            'vatRegistered' => (bool) $company->vat_registered,
            'vatRate' => $company->vatRate(),
            'canManage' => EnforceModuleAccess::canWrite($request->user(), 'invoices'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => 'required|exists:users,id',
            'months' => ['required', Rule::in(array_keys(RecurringInvoice::FREQUENCIES))],
            'starts_on' => 'required|date|after:1990-01-01|before:+2 years',
            'first_due' => 'nullable|date|after_or_equal:today',
        ] + $this->contentRules());
        $firstDue = $data['first_due'] ?? null;
        unset($data['first_due']);

        $first = $this->service->start($data + ['created_by' => $request->user()->id], $firstDue);

        return $first
            ? redirect()->route('web.invoices.show', $first)->with('success', "{$data['name']} is set up. Check the first invoice, then send it.")
            : back()->with('success', "{$data['name']} is set up.");
    }

    public function update(Request $request, RecurringInvoice $recurring): RedirectResponse
    {
        $this->service->change($recurring, $request->validate($this->contentRules()));

        return back()->with('success', "{$recurring->name} is updated. Invoices already sent stay as they are.");
    }

    public function stop(RecurringInvoice $recurring): RedirectResponse
    {
        $open = $this->service->end($recurring);

        return back()->with('success', "{$recurring->name} is stopped. No more invoices or renewal reminders."
            .($open ? ' The client already has '.implode(', ', $open).'. Cancel it if they are not renewing.' : ''));
    }

    private function contentRules(): array
    {
        return [
            'name' => 'required|string|max:150',
            'currency' => 'required|string|size:3',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string|max:1000',
            'lines' => 'required|array|min:1|max:20',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.unit_price' => 'required|numeric|min:0|max:999999999',
        ];
    }

    private function row(RecurringInvoice $r, CompanySetting $company): array
    {
        // The oldest renewal still waiting for payment decides the expiry date. With none waiting,
        // a renewal invoice that was cancelled or deleted means the last paid period still counts.
        $invoice = $r->invoices->first(fn (Invoice $i) => ! $i->trashed() && ! in_array($i->status, ['paid', 'cancelled'], true));
        $last = $r->invoices->last();
        $dropped = ! $invoice && $last && ($last->trashed() || $last->status === 'cancelled');
        $expires = ($invoice ?? ($dropped ? $last : null))?->expires_on ?? $r->renews_on;
        $subtotal = array_sum(array_column($r->lines, 'unit_price'));

        return $r->only('id', 'name', 'lines', 'currency', 'tax_rate', 'notes', 'months') + [
            'client' => $r->client?->name,
            'price' => round($subtotal * (1 + $company->vatRate($r->tax_rate) / 100), 2),
            'expires_on' => $expires->toDateString(),
            'days_left' => (int) today()->diffInDays($expires),
            'invoice' => $invoice ? ['id' => $invoice->id, 'number' => $invoice->number, 'sent' => $invoice->status !== 'draft'] : null,
            'dropped' => $dropped,
            'invoice_on' => $expires->subDays($r->leadDays())->toDateString(),
            'stopped' => $r->ended_at !== null,
        ];
    }
}
