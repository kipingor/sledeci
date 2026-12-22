<?php

namespace App\Services\Outreach;

use App\Models\BusinessProfile;
use App\Services\AI\AiClientInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Companies with a website on OpenStreetMap, in the owner's regions and target industries. */
class OsmCompanySource
{
    private const KEYS = ['amenity', 'shop', 'office', 'tourism', 'craft', 'healthcare', 'industrial', 'leisure', 'man_made'];

    /** Pages on these hosts are not the company's own website. */
    private const NOT_A_WEBSITE = ['facebook.com', 'instagram.com', 'twitter.com', 'x.com', 'linkedin.com', 'youtube.com', 'tiktok.com', 'wa.me', 'linktr.ee', 'google.com', 'goo.gl', 'booking.com', 'tripadvisor.com'];

    public function __construct(private AiClientInterface $ai) {}

    /** @return list<array{company: string, website: string, domain: string}> */
    public function companies(BusinessProfile $profile): array
    {
        $tags = $this->tags($profile);
        $regions = array_filter(array_map(fn ($r) => trim(str_replace(['"', '\\'], '', (string) $r)), $profile->target_regions ?? []));
        if ($tags === [] || $regions === []) {
            return [];
        }

        $areas = '';
        foreach ($regions as $region) {
            foreach ([$region, "{$region} County"] as $name) {
                $areas .= "area[\"name\"=\"{$name}\"][\"boundary\"=\"administrative\"];";
            }
        }
        $wanted = '';
        foreach ($tags as [$key, $value]) {
            foreach (['website', 'contact:website'] as $site) {
                $wanted .= "nwr[\"{$key}\"=\"{$value}\"][\"name\"][\"{$site}\"](area.a);";
            }
        }

        $result = Http::asForm()->timeout(90)
            ->withUserAgent('Sledeci-Outreach/1.0')
            ->post(config('services.overpass.url'), [
                'data' => "[out:json][timeout:60];({$areas})->.a;({$wanted});out tags 1000;",
            ])->throw()->json();

        // Overpass reports its own failures with status 200: an HTML page, or a "remark" beside partial results.
        $elements = $result['elements'] ?? null;
        if (! is_array($elements) || ($elements === [] && isset($result['remark']))) {
            throw new RuntimeException('The company search server failed: '.($result['remark'] ?? 'no results in its answer'));
        }

        return collect($elements)
            ->map(fn ($e) => self::company($e['tags']['name'] ?? '', $e['tags']['website'] ?? $e['tags']['contact:website'] ?? ''))
            ->filter()->unique('domain')->values()->all();
    }

    /** @return array{company: string, website: string, domain: string}|null */
    public static function company(string $name, string $website): ?array
    {
        $website = trim(explode(';', $website)[0]);
        if ($website !== '' && ! preg_match('#^https?://#i', $website)) {
            $website = 'https://'.$website;
        }
        $host = strtolower((string) parse_url($website, PHP_URL_HOST));
        $domain = preg_replace('/^www\./', '', $host);

        if (trim($name) === '' || strlen($website) > 255 || ! str_contains($domain, '.')) {
            return null;
        }
        foreach (self::NOT_A_WEBSITE as $other) {
            if ($domain === $other || str_ends_with($domain, '.'.$other)) {
                return null;
            }
        }

        return ['company' => mb_substr(trim($name), 0, 255), 'website' => $website, 'domain' => $domain];
    }

    /**
     * The AI turns "hotels and private clinics" into map categories, once per wording.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function tags(BusinessProfile $profile): array
    {
        $wanted = json_encode(['ideal_client' => $profile->ideal_client, 'industries' => $profile->target_industries]);
        $cacheKey = 'outreach:osm-tags:'.md5($wanted);
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $keys = implode(', ', self::KEYS);
        $raw = $this->ai->chat(<<<PROMPT
        List the OpenStreetMap tags that best match the kind of company described here.
        {$wanted}

        Use only these keys: {$keys}. Give at most 8 real, commonly used tags, most relevant first.
        Reply with JSON only: {"tags": ["tourism=hotel", "amenity=clinic"]}
        PROMPT, ['max_tokens' => 300, 'tier' => 'fast']);

        $tags = [];
        foreach (AiJson::parse($raw)['tags'] ?? [] as $tag) {
            [$key, $value] = array_pad(explode('=', (string) $tag, 2), 2, '');
            // These go into a query, so only plain tag names pass.
            if (in_array($key, self::KEYS, true) && preg_match('/^[a-z0-9_]+$/', $value)) {
                $tags[] = [$key, $value];
            }
        }
        $tags = array_slice($tags, 0, 8);
        if ($tags !== []) {
            Cache::put($cacheKey, $tags, now()->addDays(30));
        }

        return $tags;
    }
}
