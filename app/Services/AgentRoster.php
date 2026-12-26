<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\Mailbox;
use App\Models\MarketingPost;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Prospect;
use App\Models\ProspectEmail;
use App\Models\Tender;
use App\Models\User;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use App\Services\Dashboard\DailyBriefingService;
use App\Services\Proposal\CallProposals;
use Illuminate\Support\Collection;
use Sledeci\Accounting\Models\Invoice;

/** Every agent on one list: its job, what it may never do, whether it is on, and what it did this week. */
class AgentRoster
{
    /** Agents that can be switched, with the profile column that holds it. Null: the agents_off list. */
    public const SWITCHES = [
        'brief' => 'morning_brief_enabled',
        'tenders' => 'tenders_enabled',
        'outreach' => 'outreach_enabled',
        'marketing' => 'marketing_enabled',
        'proposals' => 'proposals_enabled',
        'invoice_chaser' => null,
        'quiet_customers' => null,
        'project_updates' => null,
    ];

    private Collection $events;

    public function __construct(
        private AiClientInterface $ai,
        private DailyBriefingService $briefing,
        private InvoiceChaser $chaser,
        private QuietCustomers $quiet,
        private ProjectUpdates $updates,
        private PostWriter $writer,
        private CallProposals $proposals,
    ) {}

    public function forAdmin(User $user): array
    {
        $profile = BusinessProfile::current();
        $this->events = AuditLog::where('created_at', '>=', now()->subWeek())
            ->groupBy('auditable_type', 'event')->selectRaw('auditable_type, event, COUNT(*) as n')->get();
        $search = $profile->tenders_enabled ? $this->briefing->tenderSearch($user) : null;
        $mailboxes = Mailbox::where('leads_enabled', true)->count();

        return [
            $this->agent('brief', 'Morning brief', 'Tells you each morning what came in, what closed, what is at risk and what needs your decision.',
                'It only reads and reports.', '/dashboard', $profile->morning_brief_enabled,
                [$this->did(BusinessProfile::class, 'agent_morning_brief', 'sent')]),
            $this->agent('invoice_chaser', 'Invoice chaser', 'Drafts reminders for late invoices and for renewals coming up.',
                'It cannot send, change a price or agree to a payment plan.', '/invoices/reminders', $profile->agentOn('invoice_chaser'),
                [$this->did(Invoice::class, 'reminder_sent', 'sent by your team'), $this->did(Invoice::class, 'reminder_skipped', 'skipped')],
                $this->chaser->waiting()->count()),
            $this->agent('quiet_customers', 'Customer keeper', 'Spots customers who have stopped buying and drafts a check-in.',
                'It cannot send, or offer a discount.', '/clients/quiet', $profile->agentOn('quiet_customers'),
                [$this->did(User::class, 'checkin_sent', 'sent by your team'), $this->did(User::class, 'checkin_skipped', 'skipped')],
                $this->quiet->waiting()->count()),
            $this->agent('project_updates', 'Project reporter', 'Drafts a weekly update for the client of each active project.',
                'It cannot send, and it tells you about late work instead of the client.', '/projects/updates', $profile->agentOn('project_updates'),
                [$this->did(Project::class, 'project_update_sent', 'sent by your team'), $this->did(Project::class, 'project_update_skipped', 'skipped')],
                $this->updates->waiting($user)->count()),
            $this->agent('tenders', 'Tender scout', 'Reads new government tenders every morning, scores them against your business and drafts the bid for those you pursue.',
                'It cannot submit a bid.', '/tenders', $profile->tenders_enabled,
                [$this->did(Tender::class, 'agent_found', 'found'), $this->did(Tender::class, 'agent_pursued', 'pursued')],
                Tender::where('status', 'found')->count(), ($search['tone'] ?? null) === 'problem' ? $search['text'] : null, '/settings/tender-agent'),
            $this->agent('outreach', 'Outreach agent', 'Finds companies that fit your business on working days and drafts the first email and follow-ups.',
                'It cannot send. Companies that opt out are never contacted again.', '/prospects', $profile->outreach_enabled,
                [$this->did(Prospect::class, 'agent_ready', 'drafted'), $this->did(Prospect::class, 'outreach_sent', 'sent by you'), $this->did(Prospect::class, 'outreach_replied', 'replied')],
                ProspectEmail::readyToSend()->count(), $this->outreachProblem($profile), '/settings/outreach-agent'),
            $this->agent('marketing', 'Post writer', 'Drafts a social media post every working day from your business profile.',
                'It cannot post, make an offer or claim something your profile does not say.', '/marketing', $profile->marketing_enabled,
                [$this->did(MarketingPost::class, 'agent_drafted', 'drafted'), $this->did(MarketingPost::class, 'post_posted', 'posted by you'), $this->did(MarketingPost::class, 'post_skipped', 'skipped')],
                MarketingPost::where('status', 'draft')->count(), $profile->marketing_enabled ? $this->aiProblem($this->writer->problem()) : null),
            $this->agent('proposals', 'Proposal writer', 'Drafts a proposal from your notes soon after you log a call or meeting.',
                'It cannot set a price or send. Numbers and claims it cannot trace are marked for you to check.', '/proposals', $profile->proposals_enabled,
                [$this->did(Proposal::class, 'agent_drafted', 'drafted'), $this->did(Proposal::class, 'proposal_sent', 'sent by your team'), $this->did(Proposal::class, 'proposal_discarded', 'discarded')],
                $this->proposals->drafts($user)->count(), $profile->proposals_enabled ? $this->aiProblem($this->proposals->problem()) : null),
            // Each person decides for their own mailbox, so there is no switch for it here.
            $this->agent('email_leads', 'Email lead finder', 'Suggests a lead when an email in your mailbox looks like new business.',
                "It reads only the mailboxes of people who switched it on. On now for: {$mailboxes}.", '/email-leads', $mailboxes > 0, []),
        ];
    }

    private function agent(string $key, string $name, string $job, string $limit, string $href, bool $on, array $did, ?int $waiting = null, ?string $problem = null, ?string $settings = null): array
    {
        return compact('key', 'name', 'job', 'limit', 'href', 'on', 'waiting', 'problem', 'settings') + [
            'did' => array_values(array_filter($did)),
            'switchable' => array_key_exists($key, self::SWITCHES),
        ];
    }

    private function did(string $model, string $event, string $label): ?string
    {
        $count = $this->events->where('auditable_type', $model)->where('event', $event)->sum('n');

        return $count ? "{$count} {$label}" : null;
    }

    private function aiProblem(?string $problem): ?string
    {
        return match ($problem) {
            'not_ready' => 'It cannot run: your business profile is incomplete.',
            'no_ai' => 'It cannot run: no AI key is set up.',
            default => null,
        };
    }

    private function outreachProblem(BusinessProfile $profile): ?string
    {
        return match (true) {
            ! $profile->outreach_enabled => null,
            $profile->missingFor('prospector') !== [] || $profile->missingFor('outreach') !== [] => 'It cannot run: your business profile is incomplete.',
            $this->ai instanceof NullOpenAIClient => 'It cannot run: no AI key is set up.',
            default => null,
        };
    }
}
