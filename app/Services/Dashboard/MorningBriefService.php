<?php

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\BusinessProfile;
use App\Models\ContactMessage;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Models\Proposal;
use App\Models\Task;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\MorningBriefNotification;
use App\Services\ActivityService;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use App\Services\Outreach\AiJson;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Sledeci\Accounting\Models\Payment;
use Throwable;

/**
 * The owner's morning brief: what came in, what closed, what is at risk and what needs a decision.
 * Every line is counted from the records. The AI only chooses which line to start with, and it is
 * never shown names. The brief reads and reports; it changes nothing in the business.
 */
class MorningBriefService
{
    public const SECTIONS = [
        'came_in' => 'What came in',
        'closed' => 'What closed',
        'at_risk' => 'What is at risk',
        'decide' => 'What needs your decision',
    ];

    /** Things on the "needs your attention" list that are dangers rather than decisions. */
    private const RISKS = ['late_invoices', 'overdue_tasks', 'tender_deadlines', 'quiet_customers'];

    public function __construct(private AiClientInterface $ai, private CashRunwayService $runway) {}

    /** It covers the whole business, money included, so it is for administrators only. */
    public static function visibleTo(User $user): bool
    {
        return $user->hasRole(config('access.admin_role'));
    }

    public function forDashboard(User $user, array $attention): ?array
    {
        if (! self::visibleTo($user)) {
            return null;
        }

        $profile = BusinessProfile::current();
        $sections = $this->sections($user, $attention);
        $first = $this->fallback($sections);
        $saved = $profile->morning_brief;

        // This morning's AI choice stands only while its line still reads the same.
        if ($first && isset($saved['pick']) && Carbon::parse($saved['at'])->gte($this->since()->addDay())) {
            $line = $this->candidates($sections)->firstWhere('key', $saved['pick']['key']);
            if ($line && $line['text'] === $saved['pick']['text']) {
                $first = $line + ['why' => $saved['pick']['why']];
            }
        }

        return [
            'since' => $this->since()->toIso8601String(),
            'sections' => $sections,
            'first' => $first,
            'email_enabled' => $profile->morning_brief_enabled,
        ];
    }

    /** @return string what happened, for the log and the tests */
    public function send(DailyBriefingService $briefing): string
    {
        $profile = BusinessProfile::current();
        $owner = $profile->agentOwner();

        if (! $profile->isOnboarded() || ! $profile->morning_brief_enabled || ! $owner || ! self::visibleTo($owner)) {
            return 'skipped';
        }

        $sections = $this->sections($owner, $briefing->attention($owner));

        // The dashboard shows these two in their own panels; the email has no other place for them.
        $search = $briefing->tenderSearch($owner);
        if (($search['tone'] ?? null) === 'problem') {
            $sections['at_risk'][] = $this->line('tender_search', $search['text']);
        }
        $failed = collect($briefing->agentActivity())->firstWhere('key', 'automation_failures');
        if ($failed) {
            $sections['at_risk'][] = $this->line('automations', $this->count($failed['count'], 'automation run').' failed in the last 24 hours');
        }

        $pick = $this->choose($sections);
        $first = $pick ?? $this->fallback($sections);

        $profile->update(['morning_brief' => ['at' => now()->toIso8601String(), 'pick' => $pick]]);
        $owner->notify(new MorningBriefNotification($this->subject($sections), $this->emailLines($sections, $first)));
        ActivityService::log('agent_morning_brief', $profile, [], [
            'lines' => array_map('count', $sections),
            'start_with' => $first['key'] ?? null,
            'chosen_by' => $pick ? 'ai' : 'rules',
        ], $owner->id);

        return 'sent';
    }

    /** @return array<string, list<array{key: string, text: string, detail: ?string, href: ?string, urgent: bool}>> */
    private function sections(User $user, array $attention): array
    {
        $attention = collect($attention)->map(fn ($item) => $this->line(
            $item['key'], "{$item['count']} {$item['label']}", null, $item['href'], $item['tone'] === 'urgent'
        ))->keyBy('key');

        return [
            'came_in' => $this->cameIn(),
            'closed' => $this->closed(),
            'at_risk' => $this->atRisk($user, $attention),
            'decide' => [...$this->newTenders($user), ...$attention->except(self::RISKS)->values()],
        ];
    }

    private function cameIn(): array
    {
        $since = $this->since();
        // By when it was recorded: a payment typed in today for last week is news today.
        $payments = Payment::with('invoice.client:id,name')->where('created_at', '>=', $since)->latest('amount')->get();
        $leads = Lead::where('created_at', '>=', $since)->latest()->get(['id', 'title']);
        $messages = ContactMessage::where('created_at', '>=', $since)->latest()->get(['id', 'name', 'company']);

        return $this->lines([
            $payments->isEmpty() ? null : $this->line('payments',
                $payments->groupBy('currency')->map(fn ($p, $currency) => $this->money($p->sum('amount'), $currency))->implode(' and ')
                    .' received in '.$this->count($payments->count(), 'payment'),
                $this->names($payments->map(fn ($p) => $p->invoice?->client?->name ?: $p->invoice?->buyer_name)),
                route('web.payments.index')),
            $leads->isEmpty() ? null : $this->line('leads', $this->count($leads->count(), 'new lead'),
                $this->names($leads->pluck('title')), route('web.leads.index')),
            // No page lists these yet; each one was emailed to the company address.
            $messages->isEmpty() ? null : $this->line('messages', $this->count($messages->count(), 'message').' from your website, also in your company email',
                $this->names($messages->map(fn ($m) => $m->company ?: $m->name))),
        ]);
    }

    private function closed(): array
    {
        $since = $this->since();
        $moved = fn (string $model) => AuditLog::where('auditable_type', $model)->where('event', 'stage_changed')->where('created_at', '>=', $since)->pluck('auditable_id');
        $tenders = Tender::whereIn('id', $moved(Tender::class))->where('status', 'won')->get(['id', 'title']);
        $deals = Opportunity::whereIn('id', $moved(Opportunity::class))->whereIn('stage', ['closed_won', 'closed_lost'])->get()->groupBy(fn ($deal) => $deal->stage->value);
        $won = $deals->get('closed_won', collect());
        $lost = $deals->get('closed_lost', collect());
        // A won lead usually becomes a won deal: count it once.
        $leads = Lead::won()->where('won_at', '>=', $since)->whereNotIn('id', $won->pluck('lead_id')->filter())->get(['id', 'title']);
        $proposals = Proposal::with(['lead:id,title', 'opportunity:id,title'])->where('accepted_at', '>=', $since)->get();
        $projects = Project::where('status', 'completed')->where('completed_at', '>=', $since)->get(['id', 'name']);

        return $this->lines([
            $tenders->isEmpty() ? null : $this->line('tenders_won', $this->count($tenders->count(), 'tender').' won', $this->names($tenders->pluck('title')), route('web.tenders.index')),
            $won->isEmpty() ? null : $this->line('deals_won', $this->count($won->count(), 'deal').' won', $this->names($won->pluck('title')), route('web.opportunities.index')),
            $leads->isEmpty() ? null : $this->line('leads_won', $this->count($leads->count(), 'lead').' won', $this->names($leads->pluck('title')), route('web.leads.index')),
            $proposals->isEmpty() ? null : $this->line('proposals_accepted', $this->count($proposals->count(), 'proposal').' accepted',
                $this->names($proposals->map(fn ($p) => $p->opportunity?->title ?: $p->lead?->title)), route('web.proposals.index')),
            $projects->isEmpty() ? null : $this->line('projects_done', $this->count($projects->count(), 'project').' finished', $this->names($projects->pluck('name')), route('web.projects.index')),
            $lost->isEmpty() ? null : $this->line('deals_lost', $this->count($lost->count(), 'deal').' lost', $this->names($lost->pluck('title')), route('web.opportunities.index')),
        ]);
    }

    /** @param Collection<string, array> $attention */
    private function atRisk(User $user, Collection $attention): array
    {
        $running = ['planning', 'active'];
        $tasks = Task::where('status', '!=', 'done')->whereDate('due_date', '<', today())->count();
        $projects = Project::whereIn('status', $running)->whereDate('end_date', '<', today())->orderBy('end_date')->get(['id', 'name']);
        $risks = ProjectRisk::with('project:id,name')->whereHas('project', fn ($q) => $q->whereIn('status', $running))
            ->whereNot('status', 'closed')->whereRaw('probability * impact >= 15')->get();
        $deals = Opportunity::active()->whereDate('expected_close_date', '<', today())->orderByDesc('estimated_value')->get(['id', 'title']);
        $proposals = Proposal::with(['lead:id,title', 'opportunity:id,title'])->whereIn('status', ['sent', 'viewed'])
            ->where('sent_at', '<', now()->subWeek())->oldest('sent_at')->get();

        return $this->lines([
            $attention->has('late_invoices') ? $this->lateInvoices($user, $attention['late_invoices']) : null,
            $attention->get('tender_deadlines'),
            $attention->get('quiet_customers'),
            $projects->isEmpty() ? null : $this->line('projects_late', $this->count($projects->count(), 'project').' past the end date', $this->names($projects->pluck('name')), route('web.projects.index'), true),
            $risks->isEmpty() ? null : $this->line('project_risks', $this->count($risks->count(), 'high project risk').' still open', $this->names($risks->map(fn ($r) => $r->project->name)), route('web.projects.index')),
            $tasks === 0 ? null : $this->line('team_tasks_late', $this->count($tasks, 'task').' overdue across the team', null, route('web.projects.index')),
            $deals->isEmpty() ? null : $this->line('deals_late', $this->count($deals->count(), 'open deal').' past the expected close date', $this->names($deals->pluck('title')), route('web.opportunities.index')),
            $proposals->isEmpty() ? null : $this->line('proposals_quiet', $this->count($proposals->count(), 'proposal').' unanswered for over a week',
                $this->names($proposals->map(fn ($p) => $p->opportunity?->title ?: $p->lead?->title)), route('web.proposals.index')),
        ]);
    }

    private function lateInvoices(User $user, array $line): array
    {
        $runway = $this->runway->forUser($user);
        $late = collect($runway['invoices'])->where('day', '<', 0);
        $most = $late->sortByDesc('amount')->first();
        if (! $most) {
            return $line;
        }

        // A total that leaves out invoices without an exchange rate would read as the whole amount.
        $total = $runway['unconverted'] ? '' : ', '.$this->money($late->sum('amount'), $runway['currency']).' in total';

        return [...$line, 'text' => $line['text'].$total,
            'detail' => "Largest: {$most['client']}, ".$this->money($most['amount'], $runway['currency']).', '.$this->count(-$most['day'], 'day').' late'];
    }

    private function newTenders(User $user): array
    {
        $tenders = Tender::where('owner_id', $user->id)->where('status', 'found')
            ->where(fn ($q) => $q->whereNull('submission_deadline')->orWhereDate('submission_deadline', '>=', today()))
            ->orderByDesc('fit_score')->get(['id', 'title']);

        return $tenders->isEmpty() ? [] : [$this->line('new_tenders', $this->count($tenders->count(), 'tender').' to pursue or dismiss',
            $this->names($tenders->pluck('title')), route('web.tenders.index', ['status' => 'found']))];
    }

    // ── Where to start ──

    /** The AI's choice of line, or null when there is no AI, nothing to choose, or an answer that cannot be trusted. */
    private function choose(array $sections): ?array
    {
        $lines = $this->candidates($sections);
        if ($lines->count() < 2 || $this->ai instanceof NullOpenAIClient) {
            return null;
        }

        $list = $lines->map(fn ($line) => "{$line['key']}: {$line['text']}")->implode("\n");
        try {
            $answer = AiJson::parse($this->ai->chat(<<<PROMPT
            You advise the owner of a small business in Kenya. This is everything at risk or waiting for a decision this morning:

            {$list}

            Choose the one to deal with first: money the business is owed or could lose soonest comes before routine work.
            Use only the facts above. Do not add numbers, names or events.
            Reply with JSON only: {"key": "<key from the list>", "why": "<one plain sentence, at most 25 words>"}
            PROMPT, ['max_tokens' => 200, 'temperature' => 0.2, 'tier' => 'fast']));
        } catch (Throwable $e) {
            Log::warning('Morning brief: the AI could not choose a first step', ['error' => $e->getMessage()]);

            return null;
        }

        $line = $lines->firstWhere('key', $answer['key'] ?? null);
        $why = is_string($answer['why'] ?? null) ? trim($answer['why']) : '';
        preg_match_all('/\d+/', $why, $said);
        preg_match_all('/\d+/', $list, $known);

        return $line && $why !== '' && mb_strlen($why) <= 240 && array_diff($said[0], $known[0]) === []
            ? $line + ['why' => $why]
            : null;
    }

    private function fallback(array $sections): ?array
    {
        $lines = $this->candidates($sections);

        return $lines->firstWhere('urgent', true) ?? $lines->first();
    }

    private function candidates(array $sections): Collection
    {
        return collect([...$sections['at_risk'], ...$sections['decide']]);
    }

    // ── Wording ──

    private function subject(array $sections): string
    {
        $risks = count($sections['at_risk']);
        $decisions = count($sections['decide']);

        return $risks + $decisions === 0
            ? 'Your morning brief: nothing needs you today'
            : 'Your morning brief: '.$this->count($decisions, 'thing').' to decide, '.$risks.' at risk';
    }

    private function emailLines(array $sections, ?array $first): array
    {
        $lines = $first ? ['**Start here:** '.$this->plain($first['text']).'.'.(isset($first['why']) ? ' '.$this->plain($first['why']) : '')] : [];

        foreach (self::SECTIONS as $key => $title) {
            $lines[] = "**{$title}**";
            foreach ($sections[$key] as $line) {
                $lines[] = '• '.$this->plain($line['text']).($line['detail'] ? ' ('.$this->plain($line['detail']).')' : '');
            }
            if ($sections[$key] === []) {
                $lines[] = 'Nothing new.';
            }
        }

        return $lines;
    }

    /** Lead titles and website messages are written by strangers: no Markdown or links from them in the owner's email. */
    private function plain(string $text): string
    {
        return trim(preg_replace(['~\S*(://|www\.)\S*~i', '/[\[\]<>*_`#|\\\\\r\n]+/'], ['(link removed)', ' '], $text));
    }

    private function line(string $key, string $text, ?string $detail = null, ?string $href = null, bool $urgent = false): array
    {
        return compact('key', 'text', 'detail', 'href', 'urgent');
    }

    private function lines(array $lines): array
    {
        return array_values(array_filter($lines));
    }

    /** The first two names, then how many more. */
    private function names(Collection $names): ?string
    {
        $names = $names->filter()->unique()->values();
        $more = $names->count() - 2;

        return $names->isEmpty() ? null
            : $names->take(2)->map(fn ($name) => Str::limit($name, 60))->implode('; ').($more > 0 ? " and {$more} more" : '');
    }

    private function count(int $n, string $noun): string
    {
        return "{$n} ".Str::plural($noun, $n);
    }

    private function money(float $amount, string $currency): string
    {
        return "{$currency} ".number_format($amount);
    }

    /** The brief covers the day up to the last 07:00 in Nairobi, plus whatever has happened since. */
    private function since(): CarbonInterface
    {
        $now = now('Africa/Nairobi');
        $latest = $now->setTime(7, 0);

        return ($now->lt($latest) ? $latest->subDay() : $latest)->subDay()->utc();
    }
}
