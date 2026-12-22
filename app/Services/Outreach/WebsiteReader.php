<?php

namespace App\Services\Outreach;

use App\Models\Prospect;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads a company's home page and its contact/about/team pages. The address comes from
 * a public map or a form, so every request is checked and pinned to a public IP:
 * otherwise a listing could point the server at itself or the hosting provider.
 */
class WebsiteReader
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const MAX_EXTRA_PAGES = 3;

    /** @return array{text: string, emails: list<string>}|null null when the site can't be read */
    public function read(string $url): ?array
    {
        [$html, $base] = $this->fetch($url) ?? [null, $url];
        if ($html === null) {
            return null;
        }

        $pages = [$html];
        foreach ($this->usefulLinks($html, $base) as $link) {
            if ($page = $this->fetch($link)) {
                $pages[] = $page[0];
            }
        }

        $host = $this->host($base);
        $emails = array_unique(array_merge(...array_map(fn ($p) => $this->emails($p, $host), $pages)));
        // Shared company mailboxes first: they are the ones we may write to without consent worries.
        usort($emails, fn ($a, $b) => Prospect::isCompanyMailbox($b) <=> Prospect::isCompanyMailbox($a));

        return [
            'text' => implode("\n\n", array_map(fn ($p) => mb_substr($this->text($p), 0, 4000), $pages)),
            'emails' => $emails,
        ];
    }

    /** @return array{0: string, 1: string}|null the HTML and the final URL */
    private function fetch(string $url): ?array
    {
        try {
            for ($hop = 0; $hop < 4; $hop++) {
                $parts = parse_url($url);
                $scheme = strtolower($parts['scheme'] ?? '');
                $host = $parts['host'] ?? '';
                if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['port']) || isset($parts['user'])) {
                    return null;
                }
                $ip = $this->publicIp($host);
                if (! $ip) {
                    return null;
                }

                $response = Http::timeout(15)
                    ->withUserAgent('Mozilla/5.0 (compatible; Sledeci-Outreach/1.0)')
                    ->withOptions([
                        'allow_redirects' => false,
                        'curl' => [
                            CURLOPT_RESOLVE => ["{$host}:".($scheme === 'https' ? 443 : 80).":{$ip}"],
                            CURLOPT_MAXFILESIZE => self::MAX_BYTES,
                        ],
                    ])->get($url);

                if ($response->redirect()) {
                    $url = $this->absolute($response->header('Location'), $url);

                    continue;
                }

                return $response->successful() && str_contains(strtolower($response->header('Content-Type') ?: 'text/html'), 'html')
                    ? [mb_scrub($response->body(), 'UTF-8'), $url]
                    : null;
            }
        } catch (Throwable $e) {
            Log::info('WebsiteReader: page not read', ['url' => $url, 'error' => $e->getMessage()]);
        }

        return null;
    }

    private function publicIp(string $host): ?string
    {
        $ips = $this->resolve($host);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }

    /** @return list<string> */
    protected function resolve(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }

    /** @return list<string> */
    private function usefulLinks(string $html, string $base): array
    {
        preg_match_all('/<a\b[^>]*\bhref\s*=\s*["\']([^"\'#]+)/i', $html, $m);

        return collect($m[1])
            ->map(fn ($href) => html_entity_decode(trim($href)))
            ->filter(fn ($href) => preg_match('/contact|about|team|leadership|management/i', $href) && ! preg_match('/^(mailto|tel|javascript):/i', $href))
            ->map(fn ($href) => $this->absolute($href, $base))
            ->filter(fn ($link) => $this->host($link) === $this->host($base))
            ->unique()->take(self::MAX_EXTRA_PAGES)->values()->all();
    }

    private function absolute(string $href, string $base): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return $href;
        }
        $parts = parse_url($base);
        if (str_starts_with($href, '//')) {
            return $parts['scheme'].':'.$href;
        }
        $root = $parts['scheme'].'://'.$parts['host'];

        return $root.(str_starts_with($href, '/') ? $href : preg_replace('#[^/]*$#', '', $parts['path'] ?? '/').$href);
    }

    private function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    private function text(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg)\b.*?</\1>#is', ' ', $html) ?? '';

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)))) ?? '');
    }

    /**
     * Addresses at the company's own domain or a free mail service. Others on the page
     * usually belong to the web designer or a tracker.
     *
     * @return list<string>
     */
    private function emails(string $html, string $host): array
    {
        preg_match_all('/[a-z0-9._%+-]+@(?:[a-z0-9-]+\.)+[a-z]{2,}/i', rawurldecode(html_entity_decode($html)), $m);

        return array_values(array_unique(array_filter(array_map('strtolower', $m[0]), function ($email) use ($host) {
            $domain = substr(strrchr($email, '@'), 1);

            return filter_var($email, FILTER_VALIDATE_EMAIL)
                && ! str_starts_with($email, 'noreply') && ! str_starts_with($email, 'no-reply')
                && ($domain === $host || str_ends_with($host, '.'.$domain) || Prospect::isFreeMail($domain));
        })));
    }
}
