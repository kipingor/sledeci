<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceModuleAccess;
use App\Models\BusinessProfile;
use App\Services\ActivityService;
use App\Services\InvoiceChaser;
use App\Services\MessagingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Sledeci\Accounting\Http\Controllers\InvoiceController;
use Sledeci\Accounting\Models\Invoice;

/** The invoice chaser's page. Who may open it and who may send follow the "invoices" module. */
class InvoiceReminderController extends Controller
{
    public function __construct(private InvoiceChaser $chaser) {}

    public function index(Request $request): Response
    {
        return Inertia::render('invoices/reminders', [
            'off' => ! BusinessProfile::current()->agentOn('invoice_chaser'),
            'reminders' => $this->chaser->waiting(),
            'canSend' => EnforceModuleAccess::canWrite($request->user(), 'invoices'),
        ]);
    }

    public function send(Request $request, Invoice $invoice, MessagingService $messaging): RedirectResponse
    {
        $data = $request->validate(['text' => 'required|string|max:1500', 'owed' => 'required|numeric']);

        // One at a time per invoice, so a double click or a second person cannot remind the client twice.
        $lock = Cache::lock("invoice-reminder:{$invoice->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', "A reminder for {$invoice->number} is already being sent.");
        }

        try {
            if (! $this->chaser->isWaiting($invoice)) {
                return back()->with('error', "{$invoice->number} no longer needs this reminder. It was paid, reminded or skipped in the meantime.");
            }
            if (abs($invoice->amountDue() - (float) $data['owed']) >= 0.01) {
                return back()->with('error', "The amount owed on {$invoice->number} has changed. Check the new draft before you send it.");
            }
            if ($error = InvoiceController::draftVatError($invoice)) {
                return back()->with('error', $error);
            }

            // The first renewal reminder also issues its draft invoice: both happen, or neither.
            $log = DB::transaction(function () use ($invoice, $messaging, $data) {
                $draft = $invoice->status === 'draft';
                if ($draft) {
                    $invoice->fill(['status' => 'issued', 'issue_date' => today(), 'sent_at' => now()]);
                }
                $log = $messaging->sendPaymentReminder($invoice, $data['text']);
                if ($draft && $log->status === 'sent') {
                    $invoice->save();
                }

                return $log;
            });
        } finally {
            $lock->release();
        }

        if ($log->status !== 'sent') {
            return back()->with('error', $log->exists
                ? "The reminder for {$invoice->number} could not be sent. Check your WhatsApp or SMS settings."
                : "{$invoice->number} has no phone number or email to send to. Add one to the client first.");
        }
        ActivityService::log('reminder_sent', $invoice, [], ['channel' => $log->channel, 'message_log_id' => $log->id]);

        return back()->with('success', "Reminder for {$invoice->number} sent to ".($log->to_email ?? $log->to_phone).'.');
    }

    public function skip(Invoice $invoice): RedirectResponse
    {
        ActivityService::log('reminder_skipped', $invoice);

        return back()->with('success', "Skipped this reminder for {$invoice->number}.");
    }
}
