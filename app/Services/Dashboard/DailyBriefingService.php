<?php

namespace App\Services\Dashboard;

use App\Models\MarketingPost;
use App\Models\ApprovalRequest;
use App\Models\AutomationLog;
use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\ContactFollowUp;
use App\Models\EmailSuggestion;
use App\Models\Lead;
use App\Models\Mailbox;
use App\Models\Task;
use App\Models\Tender;
use App\Models\ProspectEmail;
use App\Models\User;
use App\Http\Middleware\EnforceModuleAccess;
use App\Services\InvoiceChaser;
use App\Services\ProjectUpdates;
use App\Services\Proposal\CallProposals;
use App\Services\QuietCustomers;
use App\Services\Tender\TenderScout;
use App\Services\Zoho\ZohoMailClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Sledeci\Accounting\Models\Invoice;

/**
 * The "good morning" briefing on the dashboard: weather, news, inbox and the
 * things waiting on the signed-in user. Every external source is optional and
 * cached; a missing key or a failing API returns null so the card hides itself.
 */
class DailyBriefingService
{
    public function __construct(private MorningBriefService $brief) {}

    public function forUser(User $user): array
    {
        $attention = $this->safely('attention', fn () => $this->attention($user)) ?? [];

        return [
            'brief' => $this->safely('brief', fn () => $this->brief->forDashboard($user, $attention)),
            'weather' => $this->safely('weather', fn () => $this->weather()),
            'news' => $this->safely('news', fn () => $this->news()) ?? [],
            'mail' => $this->safely('mail', fn () => $this->mail($user)),
            'attention' => $attention,
            'tenders' => $this->safely('tenders', fn () => $this->tenderSearch($user)),
            'agents' => $this->safely('agents', fn () => $this->agentActivity()) ?? [],
        ];
    }

    // ── Weather (Open-Meteo: no key needed; set OPEN_METEO_API_KEY for the commercial plan) ──

    public function weather(): ?array
    {
        $city = CompanySetting::current()->company_city ?: config('services.dashboard.weather_city');

        return Cache::remember('briefing:weather:'.md5($city), now()->addMinutes(30), function () use ($city) {
            $place = Cache::remember('briefing:geo:'.md5($city), now()->addDays(30), fn () => Http::timeout(8)
                ->get('https://geocoding-api.open-meteo.com/v1/search', ['name' => $city, 'count' => 1])
                ->throw()->json('results.0'));

            if (! $place) {
                return null;
            }

            $key = config('services.dashboard.open_meteo_key');
            $data = Http::timeout(8)->get(
                $key ? 'https://customer-api.open-meteo.com/v1/forecast' : 'https://api.open-meteo.com/v1/forecast',
                array_filter([
                    'latitude' => $place['latitude'],
                    'longitude' => $place['longitude'],
                    'current' => 'temperature_2m,apparent_temperature,weather_code,wind_speed_10m,relative_humidity_2m',
                    'daily' => 'temperature_2m_max,temperature_2m_min,precipitation_probability_max',
                    'forecast_days' => 1,
                    'timezone' => 'auto',
                    'apikey' => $key,
                ])
            )->throw()->json();

            $code = (int) ($data['current']['weather_code'] ?? 0);

            return [
                'city' => $place['name'],
                'temperature' => round($data['current']['temperature_2m'] ?? 0),
                'feels_like' => round($data['current']['apparent_temperature'] ?? 0),
                'humidity' => $data['current']['relative_humidity_2m'] ?? null,
                'wind' => round($data['current']['wind_speed_10m'] ?? 0),
                'high' => round($data['daily']['temperature_2m_max'][0] ?? 0),
                'low' => round($data['daily']['temperature_2m_min'][0] ?? 0),
                'rain_chance' => $data['daily']['precipitation_probability_max'][0] ?? null,
                'code' => $code,
                'condition' => self::weatherLabel($code),
            ];
        });
    }

    /** WMO weather interpretation codes, grouped. */
    public static function weatherLabel(int $code): string
    {
        return match (true) {
            $code === 0 => 'Clear sky',
            $code <= 2 => 'Partly cloudy',
            $code === 3 => 'Overcast',
            $code <= 48 => 'Foggy',
            $code <= 57 => 'Drizzle',
            $code <= 67, $code >= 80 && $code <= 82 => 'Rain',
            $code <= 77, $code <= 86 => 'Snow',
            default => 'Thunderstorms',
        };
    }

    // ── News (RSS: no key needed; DASHBOARD_NEWS_FEEDS takes comma-separated feed URLs) ──

    public function news(): array
    {
        $feeds = array_filter(array_map('trim', explode(',', (string) config('services.dashboard.news_feeds'))));

        return Cache::remember('briefing:news:'.md5(implode(',', $feeds)), now()->addMinutes(30), function () use ($feeds) {
            $items = [];
            foreach ($feeds as $url) {
                try {
                    $items = [...$items, ...self::parseFeed(Http::timeout(8)->get($url)->throw()->body())];
                } catch (\Throwable $e) {
                    Log::info('Briefing news feed failed', ['feed' => $url, 'error' => $e->getMessage()]);
                }
            }

            usort($items, fn ($a, $b) => strcmp($b['published_at'] ?? '', $a['published_at'] ?? ''));

            return array_slice($items, 0, 8);
        });
    }

    /** Parse an RSS 2.0 feed into headline items. */
    public static function parseFeed(string $xml): array
    {
        $feed = @simplexml_load_string($xml, options: LIBXML_NOCDATA | LIBXML_NONET);
        if (! $feed || ! isset($feed->channel->item)) {
            return [];
        }

        $items = [];
        foreach ($feed->channel->item as $item) {
            $link = (string) $item->link;
            if (! str_starts_with($link, 'https://') && ! str_starts_with($link, 'http://')) {
                continue; // only real web links go into an <a href>
            }
            $title = trim(html_entity_decode(strip_tags((string) $item->title)));
            $source = trim((string) $item->source);
            // Google News appends " - Source" to every title.
            if ($source !== '' && str_ends_with($title, ' - '.$source)) {
                $title = substr($title, 0, -strlen(' - '.$source));
            }
            $time = strtotime((string) $item->pubDate);
            $items[] = [
                'title' => $title,
                'url' => $link,
                'source' => $source ?: (string) $feed->channel->title,
                'published_at' => $time ? date(DATE_ATOM, $time) : null,
            ];
        }

        return $items;
    }

    // ── Zoho Mail: the signed-in user's own mailbox, never anyone else's ──

    public function mail(User $user): ?array
    {
        $mailbox = Mailbox::for($user);
        $zoho = $mailbox ? ZohoMailClient::for($mailbox) : null;
        if (! $zoho?->configured()) {
            return null;
        }

        return Cache::remember($mailbox->briefingCacheKey(), now()->addMinutes(5), function () use ($zoho) {
            $limit = 20;
            $messages = $zoho->messages(['status' => 'unread', 'limit' => $limit]);

            return [
                'unread' => count($messages),
                'more' => count($messages) >= $limit,
                'inbox_url' => 'https://mail.zoho.com/zm/',
                'messages' => array_map(fn ($m) => [
                    'subject' => $m['subject'] ?? '(no subject)',
                    'from' => $m['sender'] ?? $m['fromAddress'] ?? 'Unknown',
                    'summary' => mb_strimwidth(trim($m['summary'] ?? ''), 0, 140, '…'),
                    'received_at' => isset($m['receivedTime']) ? date(DATE_ATOM, (int) ($m['receivedTime'] / 1000)) : null,
                    'important' => in_array($m['flagid'] ?? '', ['important', 'followup'], true) || ($m['priority'] ?? '3') < 3,
                ], array_slice($messages, 0, 5)),
            ];
        });
    }

    // ── What is waiting on this user (local data, never cached) ──

    public function attention(User $user): array
    {
        $items = [];

        $approvals = ApprovalRequest::where('status', 'pending')->count();
        if ($approvals) {
            $items[] = ['key' => 'approvals', 'tone' => 'urgent', 'count' => $approvals,
                'label' => $approvals === 1 ? 'request waiting for your approval' : 'requests waiting for your approval',
                'href' => route('web.approvals.index')];
        }

        if (CashRunwayService::visibleTo($user)) {
            $late = Invoice::whereIn('status', ['issued', 'overdue'])->whereDate('due_date', '<', today())->count();
            if ($late) {
                $items[] = ['key' => 'late_invoices', 'tone' => 'urgent', 'count' => $late,
                    'label' => $late === 1 ? 'invoice is late and not paid' : 'invoices are late and not paid',
                    'href' => route('web.invoices.index')];
            }

            $reminders = app(InvoiceChaser::class)->waiting()->whereNotNull('route')->count();
            if ($reminders) {
                $items[] = ['key' => 'invoice_reminders', 'tone' => 'soon', 'count' => $reminders,
                    'label' => $reminders === 1 ? 'invoice reminder is ready to send' : 'invoice reminders are ready to send',
                    'href' => route('web.invoices.reminders')];
            }
        }

        if (EnforceModuleAccess::canWrite($user, 'clients')) {
            $quiet = app(QuietCustomers::class)->waiting()->whereNotNull('route')->count();
            if ($quiet) {
                $items[] = ['key' => 'quiet_customers', 'tone' => 'soon', 'count' => $quiet,
                    'label' => $quiet === 1 ? 'customer has gone quiet' : 'customers have gone quiet',
                    'href' => route('web.clients.quiet')];
            }
        }

        $updates = app(ProjectUpdates::class)->waiting($user)->whereNotNull('route')->count();
        if ($updates) {
            $items[] = ['key' => 'project_updates', 'tone' => 'soon', 'count' => $updates,
                'label' => $updates === 1 ? 'client update is ready to check and send' : 'client updates are ready to check and send',
                'href' => route('web.projects.updates')];
        }

        $proposals = EnforceModuleAccess::canWrite($user, 'proposals') ? app(CallProposals::class)->drafts($user)->count() : 0;
        if ($proposals) {
            $items[] = ['key' => 'proposal_drafts', 'tone' => 'soon', 'count' => $proposals,
                'label' => $proposals === 1 ? 'proposal needs a price and your check' : 'proposals need a price and your check',
                'href' => route('web.proposals.index')];
        }

        $posts = EnforceModuleAccess::canWrite($user, 'marketing') ? MarketingPost::where('status', 'draft')->count() : 0;
        if ($posts) {
            $items[] = ['key' => 'marketing_posts', 'tone' => 'soon', 'count' => $posts,
                'label' => $posts === 1 ? 'marketing post is ready to check' : 'marketing posts are ready to check',
                'href' => route('web.marketing.index')];
        }

        $overdue = Task::where('assigned_to', $user->id)->where('status', '!=', 'done')
            ->whereDate('due_date', '<', today())->count();
        if ($overdue) {
            $items[] = ['key' => 'overdue_tasks', 'tone' => 'urgent', 'count' => $overdue,
                'label' => $overdue === 1 ? 'of your tasks is overdue' : 'of your tasks are overdue',
                'href' => route('web.projects.index')];
        }

        $dueToday = Task::where('assigned_to', $user->id)->where('status', '!=', 'done')
            ->whereDate('due_date', today())->count();
        if ($dueToday) {
            $items[] = ['key' => 'tasks_today', 'tone' => 'soon', 'count' => $dueToday,
                'label' => $dueToday === 1 ? 'task due today' : 'tasks due today',
                'href' => route('web.projects.index')];
        }

        $tenders = Tender::whereIn('status', ['reviewing', 'drafting'])
            ->whereBetween('submission_deadline', [today(), today()->addDays(7)])->count();
        if ($tenders) {
            $items[] = ['key' => 'tender_deadlines', 'tone' => 'soon', 'count' => $tenders,
                'label' => $tenders === 1 ? 'tender closes within 7 days' : 'tenders close within 7 days',
                'href' => route('web.tenders.index')];
        }

        $followUps = ContactFollowUp::where('status', 'scheduled')->where('scheduled_at', '<=', now())->count();
        if ($followUps) {
            $items[] = ['key' => 'follow_ups', 'tone' => 'soon', 'count' => $followUps,
                'label' => $followUps === 1 ? 'drafted follow-up email is ready to send' : 'drafted follow-up emails are ready to send',
                'href' => route('web.contacts.index')];
        }

        $emailLeads = EmailSuggestion::where('user_id', $user->id)->where('status', 'suggested')->count();
        if ($emailLeads) {
            $items[] = ['key' => 'email_leads', 'tone' => 'soon', 'count' => $emailLeads,
                'label' => $emailLeads === 1 ? 'email looks like a new lead' : 'emails look like new leads',
                'href' => route('web.email-leads.index')];
        }

        if ($user->hasRole(config('access.admin_role'))) {
            $outreach = ProspectEmail::readyToSend()->count();
            if ($outreach) {
                $items[] = ['key' => 'outreach', 'tone' => 'soon', 'count' => $outreach,
                    'label' => $outreach === 1 ? 'outreach email is ready to send' : 'outreach emails are ready to send',
                    'href' => route('web.prospects.index')];
            }
        }

        if (Schema::hasTable('hr_leave_requests')) {
            $leave = DB::table('hr_leave_requests')->where('status', 'pending')->count();
            if ($leave) {
                $items[] = ['key' => 'leave', 'tone' => 'soon', 'count' => $leave,
                    'label' => $leave === 1 ? 'leave request to review' : 'leave requests to review',
                    'href' => route('web.hr.leave.index')];
            }
        }

        return $items;
    }

    /**
     * How today's tender search went, for the agent's owner and admins. Null while the agent is switched off.
     * "No matches" is only said when a search finished today: every other outcome says what went wrong.
     *
     * @return array{tone: string, text: string, href: ?string}|null
     */
    public function tenderSearch(User $user): ?array
    {
        $profile = BusinessProfile::current();
        $isOwner = $profile->agentOwner()?->is($user) ?? false;
        $missing = $profile->missingFor('tender');

        if ($missing === ['tenders_enabled'] || ! ($isOwner || $user->hasRole(config('access.admin_role')))) {
            return null;
        }

        $note = fn (string $tone, string $text, ?string $href = null) => compact('tone', 'text', 'href');
        if ($missing !== []) {
            return $note('problem', 'The tender search cannot run: your business profile is incomplete.', '/settings/tender-agent');
        }

        $now = now('Africa/Nairobi');
        $today = $now->copy()->startOfDay();
        $run = $profile->tender_last_run;
        $at = isset($run['at']) ? Carbon::parse($run['at'])->timezone('Africa/Nairobi') : null;

        if (! $at || $at->lt($today)) {
            // The search is scheduled for 06:00 in routes/console.php; allow the queue a few minutes.
            return $now->lt($today->copy()->setTime(6, 15))
                ? $note('info', "Today's tender search runs at 06:00.")
                : $note('problem', 'The tender search has not run today, so new tenders have not been checked.');
        }

        // Counted from the tenders themselves, so a second run the same day does not hide what the first one found.
        $stored = Tender::withTrashed()->where('source', 'ppip')->where('created_at', '>=', $today->copy()->utc())->get(['fit_score', 'fit_reasons']);
        $found = $stored->where('fit_score', '>=', TenderScout::FIT_THRESHOLD)->count();
        $unscored = $stored->filter(fn ($t) => $t->fit_reasons === [TenderScout::UNSCORED])->count();
        $time = $at->format('H:i');
        $list = fn (string $status) => $isOwner ? route('web.tenders.index', ['status' => $status]) : null;

        if ($run['status'] === 'running' && $at->gt($now->copy()->subMinutes(30))) {
            return $note('info', "The tender search is running now (started {$time}).");
        }

        $problem = match ($run['status']) {
            'ok' => ($run['checked'] ?? null) === 0 ? "The tenders portal returned an empty list at {$time}, so no tenders were checked." : null,
            'no_ai' => 'The tender search did not run today: no AI key is set up.',
            'source_failed' => "The tender search failed at {$time}: the tenders portal (tenders.go.ke) could not be read.",
            default => "The tender search stopped with an error (started or failed at {$time}), so today's results are incomplete.",
        };
        if (! $problem && $unscored > 0) {
            $problem = "The AI could not score {$unscored} of today's {$stored->count()} shortlisted tenders, so a match may have been missed.";
        }

        $matched = $found === 1 ? '1 new tender matches your criteria today.' : "{$found} new tenders match your criteria today.";
        if ($problem) {
            return $note('problem', $found ? "{$matched} {$problem}" : $problem, match (true) {
                $run['status'] === 'no_ai' => '/settings/ai',
                $found > 0 => $list('found'),
                $unscored > 0 => $list('dismissed'),
                default => null,
            });
        }
        if ($found) {
            return $note('found', $matched, $list('found'));
        }

        $scored = $stored->count();

        return $note('none', 'No tenders matched your criteria today. '.($scored
            ? "The search finished at {$time}; {$scored} ".($scored === 1 ? 'was' : 'were').' looked at closely and scored too low.'
            : "The search finished at {$time} and nothing new fitted your services."), $scored ? $list('dismissed') : null);
    }

    /** What the AI and automations did in the last 24 hours. */
    public function agentActivity(): array
    {
        $since = now()->subDay();
        $runs = AutomationLog::where('created_at', '>=', $since)->selectRaw('status, count(*) as n')
            ->groupBy('status')->pluck('n', 'status');

        return array_values(array_filter([
            ['key' => 'leads', 'label' => 'leads reviewed by AI',
                'count' => Lead::where('ai_reviewed', true)->where('updated_at', '>=', $since)->count(),
                'href' => route('web.leads.index')],
            ['key' => 'tenders', 'label' => 'tender documents analysed',
                'count' => Tender::where('analysis_status', 'completed')->where('updated_at', '>=', $since)->count(),
                'href' => route('web.tenders.index')],
            ['key' => 'automations', 'label' => 'automation runs completed',
                'count' => (int) ($runs['success'] ?? 0), 'href' => route('web.workflows.index')],
            ['key' => 'automation_failures', 'label' => 'automation runs failed', 'tone' => 'urgent',
                'count' => (int) ($runs['failed'] ?? 0), 'href' => route('web.workflows.index')],
        ], fn ($row) => $row['count'] > 0));
    }

    private function safely(string $part, callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            Log::warning("Dashboard briefing: {$part} unavailable", ['error' => $e->getMessage()]);

            return null;
        }
    }
}
