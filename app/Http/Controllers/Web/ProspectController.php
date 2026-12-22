<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Jobs\ResearchProspectJob;
use App\Models\BusinessProfile;
use App\Models\Contact;
use App\Models\Prospect;
use App\Models\ProspectEmail;
use App\Services\ActivityService;
use App\Services\Contact\ContactAgentService;
use App\Services\Outreach\OsmCompanySource;
use App\Services\Outreach\OutreachException;
use App\Services\Outreach\OutreachSender;
use App\Services\Zoho\ZohoMailClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Companies the outreach agent found. Admins only, see config/access.php. */
class ProspectController extends Controller
{
    public function index(Request $request, OutreachSender $sender, ZohoMailClient $zoho): Response
    {
        $request->validate(['status' => ['nullable', Rule::in(Prospect::STATUSES)]]);
        $status = $request->query('status');

        $prospects = Prospect::with('emails')
            ->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->whereIn('status', ['researching', 'ready', 'contacted', 'replied']))
            // Whatever needs a press of Send comes first.
            ->withExists(['emails as needs_you' => fn ($q) => $q->readyToSend()])
            ->orderByDesc('needs_you')->orderByDesc('fit_score')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return Inertia::render('prospects/index', [
            'prospects' => $prospects,
            'status' => $status,
            'counts' => Prospect::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'sentToday' => $sender->sentToday(),
            'dailyLimit' => (int) BusinessProfile::current()->outreach_daily_sends,
            'zohoConnected' => $zoho->configured(),
            'agentEnabled' => (bool) BusinessProfile::current()->outreach_enabled,
            // Shown under every email so the owner sees exactly what is added.
            'footers' => $prospects->getCollection()->mapWithKeys(fn (Prospect $p) => [$p->id => $sender->fullText($p, '')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['company' => 'required|string|max:255', 'website' => 'required|string|max:255']);
        $company = OsmCompanySource::company($data['company'], $data['website']);
        if (! $company) {
            return back()->withErrors(['website' => "Enter the company's own website, such as example.co.ke."]);
        }

        // A dismissed company can be tried again, unless we already wrote to it.
        $prospect = Prospect::firstWhere('domain', $company['domain']);
        if ($prospect && ($prospect->status !== 'dismissed' || $prospect->emails()->where('status', '!=', 'draft')->exists())) {
            return back()->withErrors(['website' => 'This company is already in your prospects.']);
        }
        $values = [...$company, 'owner_id' => Auth::id(), 'source' => 'manual', 'status' => 'researching'];
        $prospect ? $prospect->update($values) : $prospect = Prospect::create($values);
        ResearchProspectJob::dispatch($prospect);

        return back()->with('success', "Reading {$prospect->company}'s website. The drafts will show up here shortly.");
    }

    public function update(Request $request, Prospect $prospect): RedirectResponse
    {
        abort_unless(in_array($prospect->status, ['ready', 'contacted', 'replied', 'bounced'], true), 422);
        $data = $request->validate([
            'email' => 'sometimes|required|email|max:255',
            'status' => 'sometimes|required|in:dismissed,replied',
        ]);
        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
            if ($data['email'] !== $prospect->email) {
                $data['email_source'] = 'manual';
            }
        }
        $prospect->update($data);
        ActivityService::log('updated', $prospect, [], $data);

        return back();
    }

    public function convert(Prospect $prospect, ContactAgentService $contacts): RedirectResponse
    {
        abort_unless(in_array($prospect->status, ['ready', 'contacted', 'replied'], true), 422);

        $lead = DB::transaction(function () use ($prospect, $contacts) {
            $contact = Contact::create([
                'owner_id' => Auth::id(),
                'name' => $prospect->contact_name ?? $prospect->company,
                'role' => $prospect->contact_role,
                'company' => $prospect->company,
                'email' => $prospect->email,
                'source' => 'cold_outreach',
                'notes' => implode("\n", [$prospect->website, ...($prospect->signals ?? [])]),
                'status' => $prospect->status === 'replied' ? 'responded' : 'new',
            ]);
            $lead = $contacts->convertToLead($contact);
            $prospect->update(['status' => 'converted', 'lead_id' => $lead->id]);

            return $lead;
        });

        return redirect()->route('web.leads.show', $lead)->with('success', 'Lead created.');
    }

    public function updateEmail(Request $request, ProspectEmail $email): RedirectResponse
    {
        $data = $request->validate(['subject' => 'required|string|max:255', 'body' => 'required|string|max:5000']);
        // Conditional update, so an edit can't change an email that is being sent.
        abort_unless(ProspectEmail::whereKey($email->id)->where('status', 'draft')->update($data), 422, 'This email can no longer be edited.');

        return back()->with('success', 'Email saved.');
    }

    public function send(ProspectEmail $email, OutreachSender $sender): RedirectResponse
    {
        try {
            $sender->send($email);
        } catch (OutreachException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Sent to {$email->prospect->email}.");
    }

    /** The owner looked in Zoho's Sent folder after an unclear answer. */
    public function confirm(Request $request, ProspectEmail $email, OutreachSender $sender): RedirectResponse
    {
        $sent = $request->validate(['sent' => 'required|boolean'])['sent'];
        abort_unless($email->status === 'unconfirmed', 422);

        $sent ? $sender->markSent($email) : $email->update(['status' => 'draft']);

        return back();
    }
}
