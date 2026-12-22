<?php

namespace App\Jobs;

use App\Models\CompanySetting;
use App\Models\Tender;
use App\Notifications\TenderAgentNotification;
use App\Services\MakerCheckerService;
use App\Services\Tender\TenderAgentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** After the owner chooses Pursue: draft the bid documents, then ask for submit approval. */
class DraftTenderBidJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const DOCUMENTS = ['cover_letter', 'capability_statement', 'compliance_matrix', 'methodology'];

    public $tries = 8;

    public $timeout = 900;

    public function __construct(public Tender $tender) {}

    public function handle(TenderAgentService $agent, MakerCheckerService $makerChecker): void
    {
        // Drafting needs the analysis; wait for it rather than writing from nothing.
        if (in_array($this->tender->analysis_status, ['pending', 'processing'], true)) {
            $this->release(300);

            return;
        }

        foreach (self::DOCUMENTS as $type) {
            $agent->generateDocument($this->tender, $type);
        }

        $tender = $this->tender->refresh();
        $owner = $tender->owner;
        $needsApproval = CompanySetting::current()->makerCheckerEnabledFor('tenders');

        if ($needsApproval && $owner && $tender->approval_status !== 'pending') {
            $makerChecker->requestApproval($tender, $owner, 'submit', 'Bid documents drafted by the tender agent.');
        }

        $owner?->notify(new TenderAgentNotification('drafted', "Bid drafts ready: {$tender->title}", [
            'The tender agent drafted the cover letter, capability statement, compliance matrix and methodology.',
            "Still needed from you: {$tender->unresolvedGaps()} open question(s) and the items left on the checklist (certificates, signed forms, prices).",
            $needsApproval ? 'An approval request to submit has been raised.' : 'Read the drafts, then deliver the bid as the tender document instructs.',
        ], "/tenders/{$tender->id}"));
    }
}
