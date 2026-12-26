<?php

namespace App\Services\Contact;

use App\Models\Contact;
use App\Models\ContactFollowUp;
use App\Models\Mailbox;
use App\Services\Outreach\OutreachException;
use App\Services\Zoho\ZohoMailClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one approved email from the contact owner's own Zoho mailbox. Zoho's usage policy bars bulk
 * and automated email, so only call this when a person presses Send.
 */
class ContactMailer
{
    private const UNSURE = 'Zoho did not confirm, so this email may or may not have gone out. Check your Sent folder. If it is there, tap "I sent it myself".';

    public function __construct(private ContactAgentService $agent) {}

    public function send(Contact $contact, ?ContactFollowUp $followUp, string $subject, string $body): void
    {
        if (! $contact->email) {
            throw new OutreachException('Add their email address first.');
        }
        $mailbox = Mailbox::for($contact->owner);
        if (! $mailbox?->connected()) {
            throw new OutreachException('Connect your mailbox under Settings > Email first.');
        }

        $lock = Cache::lock("contact-email:{$contact->id}", 90);
        if (! $lock->get()) {
            throw new OutreachException('An email to this person is already being sent.');
        }

        try {
            if ($followUp ? $followUp->fresh()->status !== 'scheduled' : $contact->fresh()->email_sent_at) {
                throw new OutreachException('This email has already been sent.');
            }
            $followUp ? $followUp->update(compact('subject', 'body')) : $contact->update(['ai_email_subject' => $subject, 'ai_email_draft' => $body]);

            $this->deliver($mailbox, $contact, $subject, $body);

            $followUp ? $this->agent->markFollowUpSent($followUp) : $this->agent->markInitialEmailSent($contact);
        } finally {
            $lock->release();
        }
    }

    private function deliver(Mailbox $mailbox, Contact $contact, string $subject, string $body): void
    {
        try {
            $response = ZohoMailClient::for($mailbox)->send($contact->email, $subject, $body);
        } catch (ConnectionException) {
            throw new OutreachException(self::UNSURE);
        } catch (Throwable $e) {
            // Zoho turned down the sign-in, before any email was handed over.
            Log::warning('ContactMailer: Zoho sign-in failed', ['contact_id' => $contact->id, 'error' => $e->getMessage()]);
            throw new OutreachException('Zoho did not accept your mailbox, so nothing was sent. Connect it again under Settings > Email.');
        }

        if ($response->clientError()) {
            Log::warning('ContactMailer: Zoho refused', ['contact_id' => $contact->id, 'status' => $response->status(), 'body' => $response->body()]);
            throw new OutreachException('Zoho refused, so nothing was sent. If you connected your mailbox before Sledeci could send from it, connect it again under Settings > Email.');
        }
        if (! $response->successful()) {
            throw new OutreachException(self::UNSURE);
        }
    }
}
