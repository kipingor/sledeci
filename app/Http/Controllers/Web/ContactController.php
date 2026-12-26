<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactFollowUp;
use App\Models\Mailbox;
use App\Services\Contact\ContactAgentService;
use App\Services\Contact\ContactMailer;
use App\Services\Outreach\OutreachException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ContactController extends Controller
{
    public function __construct(private ContactAgentService $agent) {}

    public function index(Request $request)
    {
        $query = Contact::with('lead:id,title,status')
            ->where('owner_id', Auth::id());

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }
        if ($search = $request->get('search')) {
            $query->where(fn($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('company', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
            );
        }

        $contacts = $query->orderByDesc('created_at')->paginate(20)->withQueryString();

        $counts = [
            'total'        => Contact::where('owner_id', Auth::id())->count(),
            'new'          => Contact::where('owner_id', Auth::id())->where('status', 'new')->count(),
            'in_progress'  => Contact::where('owner_id', Auth::id())->whereIn('status', ['email_sent', 'following_up'])->count(),
            'responded'    => Contact::where('owner_id', Auth::id())->where('status', 'responded')->count(),
            'converted'    => Contact::where('owner_id', Auth::id())->where('status', 'converted')->count(),
            'due_today'    => Contact::where('owner_id', Auth::id())
                ->whereDate('next_follow_up_at', today())
                ->whereNotIn('status', ['converted', 'dropped'])->count(),
        ];

        return Inertia::render('contacts/index', compact('contacts', 'counts'));
    }

    public function create()
    {
        return Inertia::render('contacts/create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'email'          => 'nullable|email|max:255',
            'phone'          => 'nullable|string|max:50',
            'company'        => 'nullable|string|max:255',
            'role'           => 'nullable|string|max:255',
            'event_name'     => 'nullable|string|max:255',
            'event_location' => 'nullable|string|max:255',
            'met_at'         => 'nullable|date',
            'source'         => 'nullable|string',
            'talking_points' => 'nullable|string',
            'notes'          => 'nullable|string',
        ]);

        $contact = Contact::create([
            ...$data,
            'owner_id' => Auth::id(),
            'status'   => 'new',
        ]);

        // Saved first, so a slow connection or AI never loses the person; the page then asks for the draft.
        return redirect()->route('web.contacts.show', $contact);
    }

    public function show(Contact $contact)
    {
        $this->authorize('view', $contact);
        $contact->load(['lead:id,title,status', 'lead.opportunity:id,lead_id', 'followUps']);
        $isOwner = $contact->owner_id === Auth::id();

        return Inertia::render('contacts/show', [
            'contact' => $contact,
            'isOwner' => $isOwner,
            'mailConnected' => $isOwner && (bool) Mailbox::for(Auth::user())?->connected(),
        ]);
    }

    public function edit(Contact $contact)
    {
        $this->authorize('update', $contact);

        return Inertia::render('contacts/create', ['contact' => $contact]);
    }

    public function update(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);

        $contact->update($request->validate([
            'name'           => 'sometimes|required|string|max:255',
            'email'          => 'nullable|email|max:255',
            'phone'          => 'nullable|string|max:50',
            'company'        => 'nullable|string|max:255',
            'role'           => 'nullable|string|max:255',
            'event_name'     => 'nullable|string|max:255',
            'event_location' => 'nullable|string|max:255',
            'met_at'         => 'nullable|date',
            'source'         => 'nullable|string',
            'talking_points' => 'nullable|string',
            'notes'          => 'nullable|string',
            'status'         => 'nullable|in:new,email_sent,following_up,responded,converted,dropped',
        ]));

        return redirect()->route('web.contacts.show', $contact)->with('success', 'Contact updated.');
    }

    public function destroy(Contact $contact)
    {
        $this->authorize('delete', $contact);
        $contact->delete();
        return redirect()->route('web.contacts.index')->with('success', 'Contact removed.');
    }

    // ── AI Actions ────────────────────────────────────────────────────────

    public function regenerateEmail(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);
        abort_if($contact->email_sent_at, 422, 'This email has already been sent.');
        $tone = $request->validate(['tone' => 'nullable|in:warm,professional,concise,formal'])['tone'] ?? 'warm';

        return $this->agent->draft($contact, $tone)
            ? back()
            : back()->with('error', 'AI could not write this one, so here is a simple email you can edit.');
    }

    /** Sends the email as approved on screen, from the contact owner's own mailbox. */
    public function sendEmail(Request $request, Contact $contact, ContactMailer $mailer, ?ContactFollowUp $followUp = null)
    {
        abort_unless($contact->owner_id === Auth::id(), 403);
        $data = $request->validate(['subject' => 'required|string|max:255', 'body' => 'required|string|max:5000']);

        try {
            $mailer->send($contact, $followUp, $data['subject'], $data['body']);
        } catch (OutreachException $e) {
            throw ValidationException::withMessages(['send' => $e->getMessage()]);
        }

        return back()->with('success', "Email sent to {$contact->email}.");
    }

    public function markInitialSent(Contact $contact)
    {
        $this->authorize('update', $contact);
        if (! $contact->email_sent_at) {
            $this->agent->markInitialEmailSent($contact);
        }

        return back();
    }

    public function sendFollowUp(Contact $contact, ContactFollowUp $followUp)
    {
        $this->authorize('update', $contact);
        if ($followUp->status === 'scheduled') {
            $this->agent->markFollowUpSent($followUp);
        }

        return back();
    }

    public function updateFollowUp(Request $request, Contact $contact, ContactFollowUp $followUp)
    {
        $this->authorize('update', $contact);

        $followUp->update($request->validate([
            'subject'      => 'sometimes|required|string',
            'body'         => 'sometimes|required|string',
            'scheduled_at' => 'sometimes|required|date',
            'status'       => 'sometimes|required|in:scheduled,sent,replied,skipped',
            'reply_notes'  => 'nullable|string',
        ]));

        return response()->json(['success' => true, 'follow_up' => $followUp->fresh()]);
    }

    public function convertToLead(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);

        if (($request->validate(['as' => 'nullable|in:lead,opportunity'])['as'] ?? 'lead') === 'opportunity') {
            return redirect()->route('web.opportunities.show', $this->agent->convertToOpportunity($contact))
                ->with('success', "{$contact->name} is now an opportunity.");
        }

        return redirect()->route('web.leads.show', $contact->lead ?? $this->agent->convertToLead($contact))
            ->with('success', "{$contact->name} is now a lead.");
    }
}
