<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceModuleAccess;
use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\MessagingService;
use App\Services\QuietCustomers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** Customers who have stopped buying. Access follows the "clients" module. */
class QuietCustomerController extends Controller
{
    public function __construct(private QuietCustomers $quiet) {}

    public function index(Request $request): Response
    {
        return Inertia::render('clients/quiet', [
            'customers' => $this->quiet->waiting(),
            'off' => ! BusinessProfile::current()->agentOn('quiet_customers'),
            'stopped' => $this->quiet->stopped(),
            'canSend' => EnforceModuleAccess::canWrite($request->user(), 'clients'),
        ]);
    }

    public function send(Request $request, User $client, MessagingService $messaging): RedirectResponse
    {
        $data = $request->validate(['text' => 'required|string|max:1500']);

        // One at a time per customer, so a double click or a second person cannot write to them twice.
        $lock = Cache::lock("check-in:{$client->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', "A message to {$client->name} is already being sent.");
        }

        try {
            if (! $this->quiet->isWaiting($client)) {
                return back()->with('error', "{$client->name} no longer needs a check-in. They bought something or were contacted in the meantime.");
            }
            $company = CompanySetting::current()->documentCompany()['name'] ?? config('app.name');
            $log = $messaging->sendToClient($client, "Checking in from {$company}", $data['text'], 'check_in');
        } finally {
            $lock->release();
        }

        if ($log->status !== 'sent') {
            return back()->with('error', $log->exists
                ? "The message to {$client->name} could not be sent. Check your WhatsApp or SMS settings."
                : "{$client->name} has no phone number or email to send to. Add one first.");
        }
        ActivityService::log('checkin_sent', $client, [], ['channel' => $log->channel, 'message_log_id' => $log->id]);

        return back()->with('success', "Message sent to {$client->name}.");
    }

    public function decide(Request $request, User $client): RedirectResponse
    {
        $choice = $request->validate(['choice' => 'required|in:skipped,stopped,allowed'])['choice'];
        ActivityService::log("checkin_{$choice}", $client);

        return back()->with('success', match ($choice) {
            'skipped' => "{$client->name} is left alone for three months.",
            'stopped' => "{$client->name} will not be suggested again.",
            'allowed' => "{$client->name} can be suggested again.",
        });
    }
}
