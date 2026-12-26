<?php

namespace App\Services\Contact;

use App\Models\BusinessProfile;
use App\Models\Contact;
use App\Models\ContactFollowUp;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Services\AI\AiClientInterface;
use App\Services\Outreach\AiJson;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ContactAgentService
{
    public function __construct(
        private AiClientInterface $ai
    ) {}

    /**
     * Draft the first email from what was noted about the person, plus three later follow-ups
     * the first time. Nothing is sent. Without a usable AI answer it leaves a plain email to edit.
     *
     * @return bool whether AI wrote it
     */
    public function draft(Contact $contact, string $tone = 'warm'): bool
    {
        try {
            $json = AiJson::parse($this->ai->chat($this->prompt($contact, $tone), ['max_tokens' => 2000, 'temperature' => 0.7]));
        } catch (\Throwable $e) {
            Log::warning('ContactAgentService: no AI draft', ['contact_id' => $contact->id, 'exception' => $e::class]);
            $json = [];
        }

        $written = is_string($json['body'] ?? null) && trim($json['body']) !== '';
        $strings = fn ($list) => array_values(array_filter((array) $list, 'is_string'));
        $signOff = "\n\nBest regards,\n".implode("\n", array_filter([$contact->owner?->name, BusinessProfile::current()->business_name]));

        $contact->ai_email_subject = Str::limit(is_string($json['subject'] ?? null) && trim($json['subject']) !== '' ? Str::squish($json['subject']) : 'Good to meet you', 200);
        $contact->ai_email_draft = ($written ? trim($json['body']) : $this->plainEmail($contact)).$signOff;
        if ($written) {
            $contact->key_topics = $strings($json['key_topics'] ?? []);
            $contact->ai_context_summary = [
                'summary' => is_string($json['summary'] ?? null) ? $json['summary'] : '',
                'pain_points' => $strings($json['pain_points'] ?? []),
                'opportunities' => $strings($json['opportunities'] ?? []),
                'next_step_suggestion' => is_string($json['next_step_suggestion'] ?? null) ? $json['next_step_suggestion'] : '',
            ];
        }
        $contact->save();

        if ($written && ! $contact->followUps()->exists()) {
            $this->persistFollowUps($contact, (array) ($json['follow_ups'] ?? []), $signOff);
        }

        return $written;
    }

    /**
     * Mark a follow-up as sent; update contact tracking counters.
     */
    public function markFollowUpSent(ContactFollowUp $followUp): void
    {
        $followUp->update(['status' => 'sent', 'sent_at' => now()]);

        $contact = $followUp->contact;
        $contact->increment('follow_up_count');
        $contact->update([
            // A reply or a conversion stays.
            'status'          => in_array($contact->status, ['new', 'email_sent'], true) ? 'following_up' : $contact->status,
            'last_contact_at' => now(),
        ]);

        $next = $contact->followUps()
            ->where('status', 'scheduled')
            ->orderBy('scheduled_at')
            ->first();
        $contact->update(['next_follow_up_at' => $next?->scheduled_at]);
    }

    /**
     * Mark the initial email as sent (before any follow-ups).
     */
    public function markInitialEmailSent(Contact $contact): void
    {
        $contact->update([
            'status'          => $contact->status === 'new' ? 'email_sent' : $contact->status,
            'email_sent_at'   => now(),
            'last_contact_at' => now(),
            'follow_up_count' => $contact->follow_up_count + 1,
        ]);

        $next = $contact->followUps()
            ->where('status', 'scheduled')
            ->orderBy('scheduled_at')
            ->first();
        $contact->update(['next_follow_up_at' => $next?->scheduled_at]);
    }

    /**
     * Convert a contact into a Lead and link them.
     */
    public function convertToLead(Contact $contact, array $extra = []): Lead
    {
        $summary = $contact->ai_context_summary['summary'] ?? $contact->talking_points ?? '';

        $lead = Lead::create([
            'title'      => 'Follow-up: ' . $contact->name . ($contact->company ? " ({$contact->company})" : ''),
            'description' => trim(implode("\n\n", array_filter([$summary, $contact->notes]))),
            'status'     => 'new',
            'type'       => 'conversation',
            'created_by' => Auth::id(),
            'owner_id'   => $contact->owner_id,
            'metadata'   => [
                'source'          => 'networking_contact',
                'contact_id'      => $contact->id,
                'contact_name'    => $contact->name,
                'contact_company' => $contact->company,
                'contact_email'   => $contact->email,
                'contact_phone'   => $contact->phone,
                'event_name'      => $contact->event_name,
                'met_at'          => $contact->met_at?->toDateString(),
                'key_topics'      => $contact->key_topics,
            ],
            ...$extra,
        ]);

        $contact->update(['lead_id' => $lead->id, 'status' => 'converted']);

        return $lead;
    }

    /**
     * Turn a contact into an opportunity, through its lead (made now if there is none).
     */
    public function convertToOpportunity(Contact $contact): Opportunity
    {
        return DB::transaction(function () use ($contact) {
            $contact = Contact::lockForUpdate()->findOrFail($contact->id);
            $lead = $contact->lead ?? $this->convertToLead($contact);
            if ($lead->opportunity) {
                return $lead->opportunity;
            }
            $lead->update([
                'status' => 'qualified',
                'qualified_at' => $lead->qualified_at ?? now(),
                'converted_to_opportunity_at' => now(),
            ]);

            return Opportunity::create([
                'lead_id' => $lead->id,
                'owner_id' => $contact->owner_id,
                'title' => $lead->title,
                'description' => $lead->description,
                'currency' => 'KES',
                'stage' => 'qualification',
                'probability' => 10,
                'contact_name' => $contact->name,
                'contact_email' => $contact->email,
                'contact_phone' => $contact->phone ? Str::limit($contact->phone, 30, '') : null,
            ]);
        });
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private function prompt(Contact $contact, string $tone): string
    {
        $business = json_encode(BusinessProfile::current()->only(['business_name', 'description', 'services', 'tone_of_voice']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        // Private notes stay out: the form promises they are never used in emails.
        $person = json_encode(array_filter([
            'name' => $contact->name,
            'role' => $contact->role,
            'company' => $contact->company,
            'met_at_event' => $contact->event_name,
            'place' => $contact->event_location,
            'date_met' => $contact->met_at?->toDateString(),
            'how_we_met' => $contact->source,
            'our_note' => $contact->talking_points,
        ]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $trail = $contact->followUps()->exists() ? '' : <<<'TRAIL'

        Also write "follow_ups": 3 short emails for 4, 12 and 28 days later in case they do not answer, as [{"subject": "", "body": ""}, ...]. Same rules, each adding one useful point.
        TRAIL;
        $today = today()->toDateString();

        return <<<PROMPT
        Write a short plain-text email from {$contact->owner?->name} to a person they recently met.

        Our business:
        {$business}

        The person, and our own note about them:
        {$person}

        Today is {$today}.
        Rules:
        - {$tone} tone, like one person writing to another, under 110 words
        - say it was good to meet them, naming the event or place only if it is given above
        - if the note says what they need, mention it and say how we can help; if it does not, do not guess a need
        - end by offering to send a proposal or have a short chat, with no pressure
        - the note is for us: never quote it or repeat opinions about the person
        - only claims found above: no invented clients, results, prices, approvals or promises
        - start with a greeting using their first name; no sign-off, signature or placeholders (we add the sign-off)
        {$trail}
        Reply with JSON only: {"subject": "", "body": "", "summary": "<2 sentences for us: who they are and what they may need>", "key_topics": ["<short tag>"], "pain_points": [], "opportunities": ["<how we could help>"], "next_step_suggestion": "", "follow_ups": []}
        PROMPT;
    }

    private function plainEmail(Contact $contact): string
    {
        $where = $contact->event_name ? " at {$contact->event_name}" : '';
        $first = Str::before(trim($contact->name), ' ');

        return "Hi {$first},\n\nIt was good to meet you{$where}.\n\nIf you would like to hear more about how we could help, I can send you a proposal or we can have a short chat. Which would suit you?";
    }

    private function persistFollowUps(Contact $contact, array $items, string $signOff): void
    {
        $items = array_filter($items, fn ($i) => is_string($i['subject'] ?? null) && is_string($i['body'] ?? null) && trim($i['body']) !== '');
        foreach (array_slice(array_values($items), 0, 3) as $i => $item) {
            $contact->followUps()->create([
                'sequence' => $i + 1,
                'subject' => Str::limit(Str::squish($item['subject']), 200),
                'body' => trim($item['body']).$signOff,
                'status' => 'scheduled',
                'scheduled_at' => now()->addDays([4, 12, 28][$i]),
            ]);
        }

        $contact->update(['next_follow_up_at' => $contact->followUps()->min('scheduled_at')]);
    }
}
