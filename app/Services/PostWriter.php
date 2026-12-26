<?php

namespace App\Services;

use App\Models\BusinessProfile;
use App\Models\MarketingPost;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use App\Services\Outreach\AiJson;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Drafts social media posts from the business profile. It publishes nothing: a person copies each post out. */
class PostWriter
{
    /** No point paying for more posts while this many wait to be read. */
    public const MAX_WAITING = 5;

    private const ANGLES = [
        'a problem the ideal client has, and a first step to fix it',
        'how one of our services works, step by step',
        'a practical tip the reader can use today without buying anything',
        'what we do differently, with one example of what that means in practice',
        'a question that gets the ideal client talking about their own work',
    ];

    /** Claims and offers a post may only make when the business profile makes them. */
    private const CLAIMS = '/\b(?:certified|certification|accredited|approved|licen[sc]ed|compliant|partner(?:s|ed|ship)?|award|guarantee[ds]?|discount|offer|promotion|for free|free of charge|KRA|eTIMS|M-?Pesa|limited time)\b/i';

    public function __construct(private AiClientInterface $ai) {}

    /** The daily run: one post, unless one was already written today. */
    public function run(): string
    {
        return match (true) {
            ! BusinessProfile::current()->marketing_enabled => 'off',
            MarketingPost::whereDate('created_at', today())->exists() => 'done_today',
            default => $this->draft(),
        };
    }

    /** @return string 'drafted', or why not */
    public function draft(): string
    {
        if ($problem = $this->problem()) {
            return $problem;
        }

        return Cache::lock('post-writer', 180)->get(function () {
            if (MarketingPost::where('status', 'draft')->count() >= self::MAX_WAITING) {
                return 'enough_waiting';
            }
            try {
                // A second try, because a post with a made-up claim is thrown away.
                $body = $this->write() ?? $this->write();
            } catch (Throwable $e) {
                Log::warning('Post writer: the AI could not write a post', ['error' => $e->getMessage()]);
                $body = null;
            }
            if ($body === null) {
                return 'failed';
            }
            ActivityService::log('agent_drafted', MarketingPost::create(['body' => $body]));

            return 'drafted';
        }) ?: 'busy';
    }

    /** Why no post can be written at all, or null. */
    public function problem(): ?string
    {
        return match (true) {
            ! BusinessProfile::current()->readyFor('marketing') => 'not_ready',
            $this->ai instanceof NullOpenAIClient => 'no_ai',
            default => null,
        };
    }

    private function write(): ?string
    {
        $facts = json_encode(BusinessProfile::current()->only(['business_name', 'description', 'services', 'differentiators', 'ideal_client', 'target_regions', 'tone_of_voice']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $angle = self::ANGLES[MarketingPost::count() % count(self::ANGLES)];
        $recent = MarketingPost::latest('id')->limit(10)->pluck('body')->map(fn ($body) => '- '.str($body)->squish()->limit(200))->implode("\n") ?: 'none';

        $body = AiJson::parse($this->ai->chat(<<<PROMPT
        Write one social media post for the business below, ready for LinkedIn or Facebook.

        Our business:
        {$facts}

        Write about: {$angle}

        Our recent posts. Do not repeat their point or their opening:
        {$recent}

        Rules:
        - 40 to 120 words of plain text in our tone of voice, at most 2 hashtags, no Markdown and no placeholders
        - only facts found above: no invented clients, stories, results, numbers or quotes
        - no prices, discounts, offers, guarantees, awards, certifications, approvals or partnerships
        - do not name other companies or products

        Reply with JSON only: {"post": ""}
        PROMPT, ['max_tokens' => 600]))['post'] ?? null;

        return is_string($body) && $this->isHonest($body = trim($body), $facts) ? $body : null;
    }

    /** The prompt asks for this too, but a post goes out in public, so check it. */
    private function isHonest(string $body, string $facts): bool
    {
        preg_match_all('/\d+/', $body, $said);
        preg_match_all('/\d+/', $facts, $known);
        preg_match_all(self::CLAIMS, $body, $claims);
        $unknown = array_filter($claims[0], fn ($claim) => mb_stripos($facts, $claim) === false);

        return mb_strlen($body) >= 40 && mb_strlen($body) <= 2000
            && array_diff($said[0], $known[0]) === [] && $unknown === [] && ! preg_match('/\[[^\]]+\]/', $body);
    }
}
