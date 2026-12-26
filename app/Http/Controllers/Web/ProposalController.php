<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\ProposalMail;
use App\Models\Activity;
use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\Proposal;
use App\Services\ActivityService;
use App\Services\Proposal\CallProposals;
use App\Support\DraftGaps;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

/** Proposals drafted after a call. People see and send only those on leads they may change. */
class ProposalController extends Controller
{
    private const REASONS = [
        'not_ready' => 'Your business profile needs a name, description, services and tone of voice first.',
        'no_ai' => 'No AI key is set up. Add one under Settings > AI.',
        'not_waiting' => 'This call already has a proposal, or the lead was closed.',
        'failed' => 'The AI did not write a usable proposal. Try again in a minute.',
        'busy' => 'This proposal is already being written.',
    ];

    public function __construct(private CallProposals $proposals) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Proposal::class);
        $user = $request->user();

        return Inertia::render('proposals/index', [
            'on' => (bool) BusinessProfile::current()->proposals_enabled,
            'problem' => self::REASONS[$this->proposals->problem()] ?? null,
            'calls' => ! $user->can('create', Proposal::class) ? [] : $this->proposals->waiting()->get()
                ->filter(fn (Activity $call) => $user->can('update', $call->lead))->values()
                ->map(fn (Activity $call) => ['id' => $call->id, 'lead_id' => $call->lead_id, 'lead' => $call->lead->title, 'type' => $call->type->value,
                    'at' => $call->created_at, 'notes' => $call->description]),
            'drafts' => $this->proposals->drafts($user)->map(fn (Proposal $p) => ['id' => $p->id, 'lead_id' => $p->lead_id, 'lead' => $p->lead->title,
                'title' => $p->title ?? $p->lead->title, 'content' => $p->content, 'email' => $p->lead->metadata['contact_email'] ?? '', 'at' => $p->created_at]),
            'sent' => Proposal::with('lead')->whereNotNull('sent_at')->whereHas('lead')->latest('sent_at')->limit(20)->get()
                ->filter(fn (Proposal $p) => $user->can('view', $p))->values()
                ->map(fn (Proposal $p) => ['id' => $p->id, 'title' => $p->title ?? $p->lead->title, 'at' => $p->sent_at]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Proposal::class);
        $call = Activity::with('lead')->whereHas('lead')->findOrFail($request->validate(['activity_id' => 'required|integer'])['activity_id']);
        $this->authorize('update', $call->lead);
        $result = $this->proposals->draft($call);

        return $result === 'drafted' ? back()->with('success', 'The proposal is ready to check.') : back()->with('error', self::REASONS[$result]);
    }

    public function update(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorizeDraft($proposal);
        $proposal->update($this->text($request));

        return back()->with('success', 'Saved.');
    }

    public function pdf(Proposal $proposal)
    {
        abort_unless($proposal->lead, 404);
        $this->authorize('view', $proposal);

        return Pdf::loadView('pdf.proposal', ['proposal' => $proposal, 'company' => CompanySetting::current()->documentCompany()])
            ->setPaper('a4')->stream("Proposal-{$proposal->id}.pdf");
    }

    /** Emails the proposal as a PDF. Changes are kept even when it cannot be sent yet. */
    public function send(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorizeDraft($proposal);
        $text = $this->text($request);
        $email = $request->validate(['email' => 'required|email|max:255'])['email'];

        // One at a time per proposal, so a double click cannot email the client twice.
        $lock = Cache::lock("proposal:{$proposal->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', 'This proposal is already being sent.');
        }

        try {
            if ($proposal->refresh()->status !== 'draft') {
                return back()->with('error', 'This proposal was already sent.');
            }
            $proposal->update($text);
            if ($gap = DraftGaps::first("{$text['title']}\n{$text['content']}")) {
                return back()->with('error', "Not sent. Fill in or remove {$gap} first.");
            }
            Mail::to($email)->send(new ProposalMail($proposal));
            $proposal->update(['status' => 'sent', 'sent_at' => now()]);
        } finally {
            $lock->release();
        }
        ActivityService::log('proposal_sent', $proposal, [], ['email' => $email]);

        return back()->with('success', "Proposal sent to {$email}.");
    }

    public function destroy(Proposal $proposal): RedirectResponse
    {
        $this->authorizeDraft($proposal);
        $proposal->delete();
        ActivityService::log('proposal_discarded', $proposal);

        return back()->with('success', 'Proposal discarded.');
    }

    private function authorizeDraft(Proposal $proposal): void
    {
        abort_unless($proposal->lead, 404);
        $this->authorize('update', $proposal);
        abort_unless($proposal->status === 'draft', 409, 'This proposal was already sent.');
    }

    private function text(Request $request): array
    {
        return $request->validate(['title' => 'required|string|max:255', 'content' => 'required|string|max:50000']);
    }
}
