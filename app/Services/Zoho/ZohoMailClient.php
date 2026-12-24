<?php

namespace App\Services\Zoho;

use App\Models\Mailbox;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Zoho Mail over its REST API. Uses the mailbox in the server's .env file (see .env.example),
 * which outreach sends from, unless for() names someone's own mailbox.
 */
class ZohoMailClient
{
    private ?Mailbox $mailbox = null;

    public static function for(Mailbox $mailbox): self
    {
        $client = new self;
        $client->mailbox = $mailbox;

        return $client;
    }

    public function configured(): bool
    {
        $cfg = $this->config();

        return ! empty($cfg['client_id']) && ! empty($cfg['client_secret']) && ! empty($cfg['refresh_token']) && ! empty($cfg['account_id']);
    }

    /** @return list<array<string, mixed>> newest first */
    public function messages(array $query): array
    {
        return $this->request()->get($this->accountUrl('/messages/view'), $query)->throw()->json('data') ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function messagesFrom(string $sender): array
    {
        return $this->request()->get($this->accountUrl('/messages/search'), [
            'searchKey' => "sender:{$sender}",
            'receivedTime' => now()->getTimestampMs(), // Zoho's default skips the last 2 minutes
            'limit' => 50,
        ])->throw()->json('data') ?? [];
    }

    /** The new text of one message, without the quoted emails below it. Always plain text, never the sender's HTML. */
    public function text(string $folderId, string $messageId): string
    {
        $html = (string) $this->request(20)->get($this->accountUrl("/folders/{$folderId}/messages/{$messageId}/content"))->throw()->json('data.content');
        $html = preg_replace(['~<(style|script|head)\b.*?</\1>~is', '~\s+~', '~<br\b[^>]*>|</(p|div|tr|li|h\d)>~i'], ['', ' ', "\n"], $html);
        $text = str_replace("\u{a0}", ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5));

        return trim((string) preg_replace(['~ *\n *~', '~\n{3,}~'], ["\n", "\n\n"], $text));
    }

    /** The mailbox's own address, which Zoho requires as the sender. */
    public function address(): string
    {
        return $this->addresses()[0];
    }

    /** @return non-empty-list<string> every address the mailbox sends from or receives at, its own first */
    public function addresses(): array
    {
        return Cache::remember('zoho-mail:addresses:'.$this->key(), now()->addDay(), function () {
            $accounts = $this->request()->get(rtrim(config('services.zoho_mail.api_url'), '/').'/api/accounts')->throw()->json('data') ?? [];
            $account = collect($accounts)->first(fn ($a) => (string) ($a['accountId'] ?? '') === (string) $this->config()['account_id']);
            $own = $account['primaryEmailAddress'] ?? $account['mailboxAddress']
                ?? throw new RuntimeException('Zoho did not return an address for the account in ZOHO_MAIL_ACCOUNT_ID.');

            return array_values(array_unique(array_filter([
                $own,
                ...array_column($account['emailAddress'] ?? [], 'mailId'),
                ...array_column($account['sendMailDetails'] ?? [], 'fromAddress'),
            ])));
        });
    }

    /** Asks Zoho to send. The caller decides what each kind of failure means. */
    public function send(string $to, string $subject, string $text): Response
    {
        return $this->request(20)->post($this->accountUrl('/messages'), [
            'fromAddress' => $this->address(),
            'toAddress' => $to,
            'subject' => $subject,
            'content' => $text,
            'mailFormat' => 'plaintext',
            'encoding' => 'UTF-8',
        ]);
    }

    private function request(int $timeout = 8): PendingRequest
    {
        return Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->token()])->timeout($timeout);
    }

    private function config(): array
    {
        $cfg = config('services.zoho_mail');

        return $this->mailbox?->refresh_token ? [
            ...$cfg,
            'client_id' => $cfg['connect_client_id'] ?? null,
            'client_secret' => $cfg['connect_client_secret'] ?? null,
            'refresh_token' => $this->mailbox->refresh_token,
            'account_id' => $this->mailbox->zoho_account_id,
        ] : $cfg;
    }

    private function token(): string
    {
        $cfg = $this->config();

        return Cache::remember('zoho-mail:token:'.$this->key(), now()->addMinutes(50), fn () => Http::asForm()->timeout(8)
            ->post(rtrim($cfg['accounts_url'], '/').'/oauth/v2/token', [
                'grant_type' => 'refresh_token',
                'refresh_token' => $cfg['refresh_token'],
                'client_id' => $cfg['client_id'],
                'client_secret' => $cfg['client_secret'],
            ])->throw()->json('access_token') ?: throw new RuntimeException('Zoho returned no access token'));
    }

    private function accountUrl(string $path): string
    {
        return rtrim(config('services.zoho_mail.api_url'), '/').'/api/accounts/'.$this->config()['account_id'].$path;
    }

    /** Changes with the refresh token, so new permissions take effect at once. */
    private function key(): string
    {
        return md5($this->config()['refresh_token'].$this->config()['account_id']);
    }
}
