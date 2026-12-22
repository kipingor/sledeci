<?php

namespace App\Services\Outreach;

use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use App\Models\Prospect;
use App\Models\ProspectEmail;
use App\Notifications\OutreachAgentNotification;
use App\Services\ActivityService;
use App\Services\Zoho\ZohoMailClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Sends one prospect email through the owner's Zoho mailbox, only when a person presses Send.
 * Zoho Mail's usage policy bars bulk, promotional and automated email, so do not call this
 * from a schedule or a loop.
 */
class OutreachSender
{
    public function __construct(private ZohoMailClient $zoho) {}

    public function send(ProspectEmail $email): void
    {
        $prospect = $email->prospect;
        if (! $this->zoho->configured()) {
            throw new OutreachException('Connect Zoho Mail first. The steps are in the outreach agent settings.');
        }
        if (! $prospect->email) {
            throw new OutreachException('Add an email address for this company first.');
        }

        try {
            $this->zoho->address(); // proves the connection works before the email is claimed
            if ($email->step > 1) {
                $this->recordReplies($prospect, $this->zoho->messagesFrom(Prospect::senderKey($prospect->email)));
            }
        } catch (Throwable $e) {
            Log::warning('OutreachSender: Zoho check failed', ['error' => $e->getMessage()]);
            throw new OutreachException('Zoho Mail did not accept the connection, so nothing was sent. Check the Zoho token and try again.');
        }

        $this->claim($email);

        try {
            $response = $this->zoho->send($prospect->email, $email->subject, $this->fullText($prospect, $email->body));
        } catch (ConnectionException) {
            throw new OutreachException('Zoho did not answer, so this email may or may not have gone out. Check your Sent folder, then tell Sledeci which.');
        }

        if ($response->clientError()) {
            $email->update(['status' => 'draft']);
            Log::warning('OutreachSender: Zoho refused', ['status' => $response->status(), 'body' => $response->body()]);
            throw new OutreachException('Zoho refused to send this email, so nothing went out. The token may be missing permission to send, or Zoho may have paused your mailbox.');
        }
        if (! $response->successful()) {
            throw new OutreachException('Zoho had a problem, so this email may or may not have gone out. Check your Sent folder, then tell Sledeci which.');
        }

        $this->markSent($email);
    }

    public function markSent(ProspectEmail $email): void
    {
        DB::transaction(function () use ($email) {
            $email->update(['status' => 'sent', 'sent_at' => now()]);
            $prospect = $email->prospect;
            // A reply or opt-out that arrived meanwhile stays.
            Prospect::whereKey($prospect->id)->where('status', 'ready')->update(['status' => 'contacted']);
            $gap = ProspectScout::FOLLOW_UP_GAPS[$email->step + 1] ?? null;
            if ($gap) {
                $prospect->emails()->where('step', $email->step + 1)->update(['due_at' => now()->addDays($gap)]);
            }
            ActivityService::log('outreach_sent', $prospect, [], ['to' => $prospect->email, 'step' => $email->step, 'subject' => $email->subject]);
        });
    }

    /** What the recipient gets: the body, the signature, who we are and a free way to opt out. */
    public function fullText(Prospect $prospect, string $body): string
    {
        $profile = BusinessProfile::current();
        $company = CompanySetting::current();
        $sender = implode(', ', array_filter([$profile->business_name, $company->company_address, $company->company_city, $company->company_phone]));
        $why = $prospect->email_source === 'website'
            ? "We found this address on {$prospect->domain}."
            : "We are writing because we think our work could be useful to {$prospect->company}.";

        return implode("\n\n", array_filter([
            trim($body),
            trim((string) $profile->email_signature),
            "--\n{$sender}\n{$why} If you do not want emails from us, reply STOP or opt out here, free of charge:\n"
                .URL::signedRoute('outreach.opt-out', ['prospect' => $prospect->id]),
        ]));
    }

    public function sentToday(): int
    {
        $midnight = now('Africa/Nairobi')->startOfDay()->utc();

        return ProspectEmail::where(fn ($q) => $q->where('status', 'sent')->where('sent_at', '>=', $midnight))
            ->orWhere(fn ($q) => $q->where('status', 'unconfirmed')->where('updated_at', '>=', $midnight))
            ->count();
    }

    /** Look through the newest mail for replies and bounces from companies we wrote to. */
    public function checkInbox(): void
    {
        $contacted = Prospect::with(['owner', 'emails'])->where('status', 'contacted')->whereNotNull('email')->get();
        if ($contacted->isEmpty() || ! $this->zoho->configured()) {
            return;
        }
        $messages = $this->zoho->messages(['limit' => 200]);
        $contacted->each(fn (Prospect $p) => $this->recordReplies($p, $messages));
    }

    public function optOut(Prospect $prospect): void
    {
        if ($prospect->status !== 'opted_out') {
            $prospect->update(['status' => 'opted_out']);
            ActivityService::log('outreach_opted_out', $prospect, [], ['email' => $prospect->email], $prospect->owner_id);
        }
    }

    /** @param list<array<string, mixed>> $messages from Zoho */
    private function recordReplies(Prospect $prospect, array $messages): void
    {
        $firstSent = $prospect->emails->whereNotNull('sent_at')->min('sent_at');
        if (! $firstSent || $prospect->status !== 'contacted') {
            return;
        }
        $key = Prospect::senderKey($prospect->email);

        foreach ($messages as $m) {
            $received = (int) ($m['receivedTime'] ?? $m['receivedtime'] ?? 0);
            if ($received && $received < $firstSent->getTimestampMs()) {
                continue;
            }
            $from = strtolower(trim(html_entity_decode((string) ($m['fromAddress'] ?? '')), " <>\t"));
            $summary = html_entity_decode((string) ($m['summary'] ?? ''));

            if (str_starts_with($from, 'mailer-daemon@') || str_starts_with($from, 'postmaster@')) {
                if (stripos($summary, $prospect->email) !== false) {
                    $prospect->update(['status' => 'bounced']);

                    return;
                }

                continue;
            }
            if ($from !== $key && ! str_ends_with($from, '@'.$key)) {
                continue;
            }
            // Only the start counts: the quoted email below it contains our own opt-out line.
            if (preg_match('/^\W*(please\s+)?(stop|unsubscribe|opt[ -]?(me |us )?out|remove (me|us)|(do not|don.?t) (contact|email|write))\b/iu', $summary)) {
                $this->optOut($prospect);
                $prospect->owner->notify(new OutreachAgentNotification('opted_out', "{$prospect->company} opted out", [
                    "{$prospect->company} asked not to be emailed. Sledeci will not email them again.",
                ], '/prospects?status=opted_out'));

                return;
            }

            $prospect->update(['status' => 'replied']);
            ActivityService::log('outreach_replied', $prospect, [], ['from' => $from], $prospect->owner_id);
            $prospect->owner->notify(new OutreachAgentNotification('replied', "{$prospect->company} replied", [
                "{$prospect->company} answered your email. Their follow-ups have stopped.",
                'Read the reply in Zoho Mail, then turn them into a lead in Sledeci if it is promising.',
            ], '/prospects?status=replied'));

            return;
        }
    }

    /** All the rules, checked under a lock so two clicks can never send twice or pass the limit. */
    private function claim(ProspectEmail $email): void
    {
        DB::transaction(function () use ($email) {
            $profile = BusinessProfile::query()->lockForUpdate()->firstOrFail();
            $email->refresh();
            $prospect = $email->prospect()->lockForUpdate()->first();

            if ($email->status !== 'draft') {
                throw new OutreachException('This email has already been sent or is waiting for you to confirm it.');
            }
            if (! in_array($prospect->status, ['ready', 'contacted'], true)) {
                throw new OutreachException(match ($prospect->status) {
                    'replied' => 'They have replied, so this follow-up was not sent.',
                    'opted_out' => 'They asked not to be contacted.',
                    default => 'This company is not open for emails.',
                });
            }
            if ($reason = Prospect::blockedReason($prospect->company, $prospect->domain, $prospect->email)) {
                throw new OutreachException("Not sent. {$reason}");
            }
            if ($prospect->emails()->where('step', '<', $email->step)->where('status', '!=', 'sent')->exists()) {
                throw new OutreachException('Send the earlier email first.');
            }
            if ($email->due_at?->isFuture()) {
                throw new OutreachException('This follow-up is not due yet.');
            }
            if ($this->sentToday() >= $profile->outreach_daily_sends) {
                throw new OutreachException("You have reached today's limit of {$profile->outreach_daily_sends} emails. It protects your address from being marked as spam.");
            }

            // Not "sent" until Zoho says so; a crash from here on leaves it for a person to check.
            $email->update(['status' => 'unconfirmed']);
        });
        $email->load('prospect');
    }
}
