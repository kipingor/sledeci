<?php

namespace App\Services\Tender;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Open tenders from Kenya's Public Procurement Information Portal (tenders.go.ke).
 *
 * shortcut: this is the JSON list the portal's own website uses, not a documented API,
 * so PPRA can change it without notice; failures throw so the agent alerts the owner.
 */
class PpipTenderSource
{
    public const BASE_URL = 'https://tenders.go.ke';

    /**
     * Every open tender, reduced to the fields the agent needs.
     * Raw records carry the procuring officer's phone, email and ID number:
     * only the fields picked in normalize() leave this class.
     *
     * @return list<array<string, mixed>>
     */
    public function openTenders(int $maxPages = 200): array
    {
        $tenders = [];

        for ($page = 1; $page <= $maxPages; $page++) {
            // The portal allows 60 requests a minute and lists 80+ pages, so a full read has to wait when told to.
            $response = Http::timeout(30)->retry(5, fn (int $attempt, $e) => $this->waitMs($e), throw: false)->acceptJson()
                ->get(self::BASE_URL.'/api/active-tenders', ['page' => $page]);

            $rows = $response->json('data');
            if (! $response->successful() || ! is_array($rows)) {
                throw new RuntimeException("PPIP returned HTTP {$response->status()} for page {$page}.");
            }

            foreach ($rows as $row) {
                if (is_array($row) && ($tender = $this->normalize($row))) {
                    $tenders[] = $tender;
                }
            }

            if ($rows === [] || $page >= (int) $response->json('last_page', $page)) {
                break;
            }
        }

        return $tenders;
    }

    /** How long to pause before asking again: what a 429 says (at most 90 s), else one second. */
    private function waitMs(\Throwable $e): int
    {
        if ($e instanceof RequestException && $e->response->status() === 429) {
            return 1000 * min(90, max(1, (int) ($e->response->header('Retry-After') ?: 60)) + 1);
        }

        return 1000;
    }

    /** @return array<string, mixed>|null */
    private function normalize(array $row): ?array
    {
        $ref = $row['ocid'] ?? $row['tender_ref'] ?? $row['id'] ?? null;
        if (! $ref || empty($row['title']) || ! empty($row['terminated'])) {
            return null;
        }

        $documents = collect($row['documents'] ?? [])->filter(fn ($d) => is_array($d));
        $document = $documents->first(fn ($d) => str_contains(strtolower($this->label($d['type'] ?? $d['document_type'] ?? '') ?? ''), 'tender document'))
            ?? $documents->first();
        $path = $document['path'] ?? $document['url'] ?? $document['file'] ?? null;

        return [
            'external_ref' => 'ppip:'.$ref,
            'reference_number' => $row['tender_ref'] ?? null,
            'title' => trim((string) $row['title']),
            'issuer' => $this->label($row['pe'] ?? null),
            'category' => $this->label($row['procurement_category'] ?? null),
            'method' => $this->label($row['procurement_method'] ?? null),
            'submission' => collect($row['submission_methods'] ?? [])->map(fn ($m) => $this->label($m))->filter()->implode(', ') ?: null,
            'close_at' => $row['close_at'] ?? null,
            'is_agpo' => (bool) ($row['is_agpo'] ?? false),
            'tender_fee' => $row['tender_fee'] ?? null,
            'document_url' => $url = $path ? (str_starts_with($path, 'http') ? $path : self::BASE_URL.'/'.ltrim($path, '/')) : null,
            'source_url' => $url ?? self::BASE_URL,
        ];
    }

    /** Portal fields are sometimes plain strings, sometimes {title|name|description} objects. */
    private function label(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['title'] ?? $value['name'] ?? $value['description'] ?? null;
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
