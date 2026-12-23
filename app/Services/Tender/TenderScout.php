<?php

namespace App\Services\Tender;

use App\Jobs\AnalyzeTenderJob;
use App\Models\BusinessProfile;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderAgentNotification;
use App\Services\ActivityService;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The daily tender agent: find open tenders, keep the ones that fit the business,
 * read them, and ask the owner to Pursue or Dismiss. It never submits or pays anything.
 */
class TenderScout
{
    /** Fit score (0-100) at or above which a tender is shown to the owner. */
    public const FIT_THRESHOLD = 60;

    /** The fit reason stored when the AI gave no usable score, so it is not mistaken for a poor fit. */
    public const UNSCORED = 'The AI could not score this tender.';

    public function __construct(
        private PpipTenderSource $ppip,
        private AiClientInterface $ai,
    ) {}

    /** @return array{status: string, checked?: int, found?: int, scored?: int} */
    public function run(): array
    {
        $profile = BusinessProfile::current();
        if (! $profile->readyFor('tender')) {
            return ['status' => 'not_ready'];
        }

        $owner = $profile->agentOwner();
        if (! $owner) {
            return ['status' => 'no_owner'];
        }

        // Recorded before and after, so a run that dies half way never reads as "nothing matched" on the dashboard.
        $this->record($profile, ['status' => 'running']);

        try {
            $result = $this->scout($profile, $owner);
        } catch (Throwable $e) {
            $this->record($profile, ['status' => 'crashed']);
            throw $e;
        }
        $this->record($profile, $result);

        return $result;
    }

    private function record(BusinessProfile $profile, array $result): void
    {
        $profile->update(['tender_last_run' => $result + ['at' => now()->toIso8601String()]]);
    }

    private function scout(BusinessProfile $profile, User $owner): array
    {
        $this->sendDeadlineReminders();

        if ($this->ai instanceof NullOpenAIClient) {
            $owner->notify(new TenderAgentNotification('paused', 'Tender agent paused: no AI key', [
                'The tender agent did not run today because no AI provider is set up.',
                'Add an AI key under Settings > AI and it will start again tomorrow morning.',
            ], '/settings/ai'));

            return ['status' => 'no_ai'];
        }

        try {
            $listings = $this->ppip->openTenders();
        } catch (Throwable $e) {
            Log::error('TenderScout: PPIP fetch failed', ['error' => $e->getMessage()]);
            $owner->notify(new TenderAgentNotification('failed', 'Tender agent could not read the tenders portal', [
                'The government tenders portal (tenders.go.ke) did not answer as expected, so no new tenders were checked today.',
                'The agent will try again tomorrow. If this keeps happening the portal may have changed.',
            ]));

            return ['status' => 'source_failed'];
        }

        $candidates = $this->shortlist($listings, $profile);
        $found = [];

        foreach ($candidates as $listing) {
            [$score, $reasons] = $this->score($listing, $profile);
            $tender = $this->store($listing, $owner, $score, $reasons);

            if ($tender->status === 'found') {
                $this->attachDocumentAndAnalyse($tender, $listing['document_url']);
                $found[] = $tender;
            }
        }

        if ($found !== []) {
            $count = count($found);
            $owner->notify(new TenderAgentNotification('digest', "{$count} new tender".($count === 1 ? '' : 's').' fit your business', [
                ...array_map(fn (Tender $t) => "{$t->title} ({$t->issuer}): fit {$t->fit_score}/100, closes ".($t->submission_deadline?->format('j M Y') ?? 'date not given').'.', $found),
                'Open each one to read the analysis, then choose Pursue or Dismiss.',
            ], '/tenders?status=found'));
        }

        return ['status' => 'ok', 'checked' => count($listings), 'scored' => count($candidates), 'found' => count($found)];
    }

    /**
     * Cheap rules before any AI call: not seen before, enough time left, AGPO only
     * when the business holds AGPO, and at least one keyword hit. Capped per day.
     *
     * @param  list<array<string, mixed>>  $listings
     * @return list<array<string, mixed>>
     */
    public function shortlist(array $listings, BusinessProfile $profile): array
    {
        $seen = Tender::withTrashed()->whereIn('external_ref', array_column($listings, 'external_ref'))->pluck('external_ref')->flip();
        $earliestClose = now()->startOfDay()->addDays((int) $profile->tender_min_days);
        $hasAgpo = str_contains(strtolower(json_encode($profile->certifications ?? [])), 'agpo');
        $keywords = $this->keywords($profile);

        return collect($listings)
            ->reject(fn ($l) => isset($seen[$l['external_ref']]))
            ->filter(fn ($l) => $l['close_at'] && Carbon::parse($l['close_at'])->gte($earliestClose))
            ->reject(fn ($l) => $l['is_agpo'] && ! $hasAgpo)
            ->map(fn ($l) => $l + ['hits' => $this->hits($l, $keywords)])
            ->filter(fn ($l) => $keywords === [] || $l['hits'] > 0)
            ->sortByDesc('hits')
            ->take(max(1, (int) $profile->tender_daily_limit))
            ->values()
            ->all();
    }

    /** @return array{0: int, 1: list<string>} */
    private function score(array $listing, BusinessProfile $profile): array
    {
        $business = json_encode([
            'description' => $profile->description,
            'services' => $profile->services,
            'industries' => $profile->target_industries,
            'regions' => $profile->target_regions,
            'certifications' => $profile->certifications,
            'typical_project_size' => $profile->typical_project_size,
            'bid_notes' => $profile->bid_notes,
        ], JSON_PRETTY_PRINT);

        $tender = json_encode(array_intersect_key($listing, array_flip(['title', 'issuer', 'category', 'method', 'close_at', 'is_agpo', 'tender_fee'])), JSON_PRETTY_PRINT);

        $prompt = <<<PROMPT
        You screen government tenders for a business. Score how well this tender fits the business from 0 (no fit) to 100 (ideal), judging only by what the business can actually deliver.

        Business:
        {$business}

        Tender:
        {$tender}

        Reply with JSON only: {"score": <0-100>, "reasons": ["<short reason>", "<short reason>"]}
        PROMPT;

        try {
            $raw = $this->ai->chat($prompt, ['max_tokens' => 300, 'temperature' => 0.2]);
            preg_match('/\{.*\}/s', $raw, $m);
            $json = json_decode($m[0] ?? '', true);
            if (is_array($json) && is_numeric($json['score'] ?? null)) {
                return [max(0, min(100, (int) $json['score'])), array_values(array_map('strval', (array) ($json['reasons'] ?? [])))];
            }
        } catch (Throwable $e) {
            Log::warning('TenderScout: scoring failed', ['ref' => $listing['external_ref'], 'error' => $e->getMessage()]);
        }

        return [0, [self::UNSCORED]];
    }

    private function store(array $listing, User $owner, int $score, array $reasons): Tender
    {
        $tender = Tender::create([
            'owner_id' => $owner->id,
            'title' => Str::limit($listing['title'], 250),
            'reference_number' => $listing['reference_number'] ? Str::limit($listing['reference_number'], 100) : null,
            'issuer' => $listing['issuer'],
            'source' => 'ppip',
            'external_ref' => $listing['external_ref'],
            'source_url' => $listing['source_url'],
            'submission_deadline' => $listing['close_at'] ? Carbon::parse($listing['close_at'])->toDateString() : null,
            'currency' => 'KES',
            'fit_score' => $score,
            'fit_reasons' => $reasons,
            // Below the threshold it is kept as dismissed so it is never scored again.
            'status' => $score >= self::FIT_THRESHOLD ? 'found' : 'dismissed',
            'approval_status' => 'not_required',
            'metadata' => array_intersect_key($listing, array_flip(['category', 'method', 'submission', 'is_agpo', 'tender_fee', 'document_url'])),
        ]);

        ActivityService::log('agent_'.$tender->status, $tender, [], ['fit_score' => $score, 'fit_reasons' => $reasons], $owner->id);

        return $tender;
    }

    private function attachDocumentAndAnalyse(Tender $tender, ?string $url): void
    {
        if ($url) {
            try {
                $response = Http::timeout(60)->get($url);
                if ($response->successful() && strlen($response->body()) <= 20 * 1024 * 1024) {
                    $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION)) ?: 'pdf';
                    $path = "tenders/{$tender->owner_id}/ppip-{$tender->id}.".(in_array($ext, ['pdf', 'doc', 'docx', 'txt', 'md']) ? $ext : 'pdf');
                    Storage::disk('private')->put($path, $response->body());
                    $tender->update(['document_path' => $path, 'document_name' => basename((string) parse_url($url, PHP_URL_PATH))]);
                }
            } catch (Throwable $e) {
                Log::warning('TenderScout: document download failed', ['tender_id' => $tender->id, 'error' => $e->getMessage()]);
            }
        }

        // Without a document the analysis still runs on the title and issuer.
        $tender->update(['analysis_status' => 'pending']);
        AnalyzeTenderJob::dispatch($tender);
    }

    /** Remind owners 7 and 2 days before a tender they are working on closes. */
    public function sendDeadlineReminders(): void
    {
        Tender::with('owner')
            ->whereIn('status', ['reviewing', 'drafting'])
            ->where(fn ($q) => $q->whereDate('submission_deadline', now()->addDays(7))->orWhereDate('submission_deadline', now()->addDays(2)))
            ->get()
            ->each(function (Tender $tender) {
                $days = $tender->daysUntilDeadline();
                $tender->owner?->notify(new TenderAgentNotification('reminder', "{$days} days left: {$tender->title}", [
                    "The tender \"{$tender->title}\" closes on {$tender->submission_deadline->format('j M Y')}.",
                    "Checklist: {$tender->checklistProgress()['percent']}% done. Open questions: {$tender->unresolvedGaps()}.",
                ], "/tenders/{$tender->id}"));
            });
    }

    /** @return list<string> */
    private function keywords(BusinessProfile $profile): array
    {
        $text = strtolower(implode(' ', array_map(
            fn ($v) => is_array($v) ? implode(' ', array_filter($v, 'is_string')) : (string) $v,
            [...($profile->services ?? []), ...($profile->target_industries ?? [])],
        )));
        $stop = ['services', 'service', 'solutions', 'general', 'other', 'company', 'business'];

        $words = array_unique(preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY));

        return array_values(array_filter(array_diff($words, $stop), fn ($w) => strlen($w) >= 4));
    }

    private function hits(array $listing, array $keywords): int
    {
        $haystack = strtolower($listing['title'].' '.($listing['category'] ?? ''));

        return count(array_filter($keywords, fn ($k) => preg_match('/\b'.preg_quote($k, '/').'/', $haystack)));
    }
}
