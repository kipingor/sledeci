<?php

namespace App\Http\Controllers\Web;

use App\Events\LeadCreated;
use App\Http\Controllers\Controller;
use App\Jobs\ScanEmailLeadsJob;
use App\Models\BusinessProfile;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailSuggestion;
use App\Models\Opportunity;
use App\Services\ActivityService;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use App\Services\Contact\ContactAgentService;
use App\Services\Zoho\ZohoMailClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Emails that may be new business. Admins only, see config/access.php: they come from the owner's mailbox. */
class EmailLeadController extends Controller
{
    public function index(ZohoMailClient $zoho, AiClientInterface $ai): Response
    {
        $profile = BusinessProfile::current();

        return Inertia::render('email-leads/index', [
            'suggestions' => EmailSuggestion::where('status', 'suggested')->latest('message_at')->paginate(20),
            'enabled' => $profile->email_leads_enabled,
            'lastRun' => $profile->email_leads_last_run,
            'zohoConnected' => $zoho->configured(),
            'aiConfigured' => ! $ai instanceof NullOpenAIClient,
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $enabled = $request->validate(['enabled' => 'required|boolean'])['enabled'];
        BusinessProfile::current()->update(['email_leads_enabled' => $enabled]);
        if ($enabled) {
            ScanEmailLeadsJob::dispatch();
        }

        return back()->with('success', $enabled ? 'Sledeci is checking your last 7 days of email now.' : 'Sledeci has stopped checking your email for leads.');
    }

    public function convert(Request $request, EmailSuggestion $suggestion, ContactAgentService $contacts): RedirectResponse
    {
        $asOpportunity = $request->validate(['as' => 'required|in:lead,opportunity'])['as'] === 'opportunity';

        [$lead, $opportunity] = DB::transaction(function () use ($suggestion, $contacts, $asOpportunity) {
            $s = EmailSuggestion::lockForUpdate()->findOrFail($suggestion->id);
            abort_unless($s->status === 'suggested', 422, 'This email has already been handled.');
            $inbound = $s->direction === 'inbound';

            $contact = Contact::firstOrCreate(['email' => $s->contact_email], [
                'owner_id' => Auth::id(),
                'name' => $s->contact_name,
                'company' => $s->contact_company,
                'phone' => $s->contact_phone,
                'source' => 'other',
            ]);
            $lead = $contacts->convertToLead($contact, [
                'title' => $s->title,
                'description' => $s->summary,
                'status' => $asOpportunity ? 'qualified' : ($inbound ? 'new' : 'contacted'),
                'contacted_at' => $inbound ? null : $s->message_at,
                'qualified_at' => $asOpportunity ? now() : null,
                'converted_to_opportunity_at' => $asOpportunity ? now() : null,
                'owner_id' => Auth::id(),
                'metadata' => [
                    'source' => 'email',
                    'contact_id' => $contact->id,
                    'contact_name' => $s->contact_name,
                    'contact_company' => $s->contact_company,
                    'contact_email' => $s->contact_email,
                    'contact_phone' => $s->contact_phone,
                ],
            ]);
            $opportunity = $asOpportunity ? Opportunity::create([
                'lead_id' => $lead->id,
                'owner_id' => Auth::id(),
                'title' => $s->title,
                'description' => $s->summary,
                'currency' => 'KES',
                'stage' => 'qualification',
                'probability' => 10,
                'contact_name' => $s->contact_name,
                'contact_email' => $s->contact_email,
                'contact_phone' => $s->contact_phone,
            ]) : null;

            Email::create([
                'lead_id' => $lead->id,
                'opportunity_id' => $opportunity?->id,
                'from' => $inbound ? $s->contact_email : $s->mailbox,
                'from_name' => $inbound ? $s->contact_name : null,
                'to' => $inbound ? $s->mailbox : $s->contact_email,
                'recipient' => $inbound ? $s->mailbox : $s->contact_email,
                'subject' => $s->subject,
                'body' => nl2br(e($s->body)), // the email page prints this as HTML
                'body_plain' => $s->body,
                'direction' => $s->direction,
                'status' => 'sent',
                $inbound ? 'received_at' : 'sent_at' => $s->message_at,
                'metadata' => ['zoho_message_id' => $s->zoho_message_id],
            ]);
            // The email now lives with the lead.
            $s->update(['status' => 'converted', 'lead_id' => $lead->id, 'body' => null]);
            ActivityService::log('created_from_email', $opportunity ?? $lead, [], ['title' => $s->title, 'contact' => $s->contact_email]);

            return [$lead, $opportunity];
        });
        event(new LeadCreated($lead));

        return $opportunity
            ? redirect()->route('web.opportunities.show', $opportunity)->with('success', 'Opportunity created, with the email attached.')
            : redirect()->route('web.leads.show', $lead)->with('success', 'Lead created, with the email attached.');
    }

    /** Keeps the address, so the owner is not asked about this person again. */
    public function dismiss(EmailSuggestion $suggestion): RedirectResponse
    {
        EmailSuggestion::whereKey($suggestion->id)->where('status', 'suggested')
            ->update(['status' => 'dismissed', 'body' => null, 'summary' => null]);

        return back();
    }
}
