<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\EmailSuggestion;
use App\Models\Mailbox;
use App\Services\Zoho\ZohoMailClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Lets each user connect their own Zoho mailbox: reading, and sending emails they approve one by one. */
class MailboxController extends Controller
{
    private const SCOPES = 'ZohoMail.messages.READ,ZohoMail.messages.CREATE,ZohoMail.accounts.READ';

    public function edit(Request $request): Response
    {
        $mailbox = Mailbox::for($request->user());
        $connected = (bool) $mailbox?->connected();
        try {
            $address = $connected ? ($mailbox->address ?? ZohoMailClient::for($mailbox)->address()) : null;
        } catch (Throwable) {
            $address = null; // Zoho is unreachable; the page still works
        }

        return Inertia::render('settings/email', [
            'connected' => $connected,
            'address' => $address,
            'fromServer' => $connected && $mailbox->refresh_token === null,
            'available' => $this->available(),
            'isAdmin' => $request->user()->hasRole(config('access.admin_role')),
            'redirectUri' => route('settings.email.callback'),
        ]);
    }

    public function connect(Request $request): HttpResponse
    {
        abort_unless($this->available(), 422, 'Connecting mailboxes is not set up yet.');
        $request->session()->put('mailbox_state', $state = Str::random(40));

        return Inertia::location($this->accountsUrl('/oauth/v2/auth').'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.zoho_mail.connect_client_id'),
            'scope' => self::SCOPES,
            'redirect_uri' => route('settings.email.callback'),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->session()->pull('mailbox_state');
        abort_unless($state !== '' && hash_equals($state, (string) $request->query('state')), 403, 'This link has expired. Start again from Settings > Email.');
        $back = redirect()->route('settings.email');
        if (! $request->filled('code')) {
            return $back->with('error', 'Zoho did not connect the mailbox, so nothing changed.');
        }

        try {
            // shortcut: one Zoho data centre, the one in ZOHO_ACCOUNTS_URL; use the callback's `location` when users sit in others
            $token = Http::asForm()->timeout(20)->post($this->accountsUrl('/oauth/v2/token'), [
                'grant_type' => 'authorization_code',
                'client_id' => config('services.zoho_mail.connect_client_id'),
                'client_secret' => config('services.zoho_mail.connect_client_secret'),
                'redirect_uri' => route('settings.email.callback'),
                'code' => $request->query('code'),
            ])->throw()->json();
            if (empty($token['refresh_token']) || empty($token['access_token'])) {
                throw new RuntimeException('No tokens in the answer: '.($token['error'] ?? 'unknown'));
            }
            $accounts = Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$token['access_token']])->timeout(20)
                ->get(rtrim(config('services.zoho_mail.api_url'), '/').'/api/accounts')->throw()->json('data') ?? [];
            $account = collect($accounts)->first(fn ($a) => ! empty($a['accountId']) && ! empty($a['primaryEmailAddress']))
                ?? throw new RuntimeException('No mailbox in this Zoho account.');
        } catch (Throwable $e) {
            Log::warning('Mailbox could not be connected', ['user' => $request->user()->id, 'error' => $e->getMessage()]);

            return $back->with('error', 'Zoho did not connect the mailbox. Try again, and check that this Zoho account has a mailbox.');
        }

        $mailbox = Mailbox::updateOrCreate(['user_id' => $request->user()->id], [
            'address' => strtolower($account['primaryEmailAddress']),
            'zoho_account_id' => (string) $account['accountId'],
            'refresh_token' => $token['refresh_token'],
        ]);
        Cache::forget($mailbox->briefingCacheKey());

        return $back->with('success', "{$mailbox->address} is connected.");
    }

    public function destroy(Request $request): RedirectResponse
    {
        $mailbox = Mailbox::where('user_id', $request->user()->id)->whereNotNull('refresh_token')->firstOrFail();
        try {
            Http::asForm()->timeout(8)->post($this->accountsUrl('/oauth/v2/token/revoke'), ['token' => $mailbox->refresh_token])->throw();
        } catch (Throwable $e) {
            Log::warning('Zoho did not revoke a mailbox token', ['user' => $mailbox->user_id, 'status' => $e->getCode()]);
        }
        // Emails already turned into leads stay; unanswered questions go with the mailbox.
        EmailSuggestion::where('user_id', $mailbox->user_id)->where('status', 'suggested')->delete();
        Cache::forget($mailbox->briefingCacheKey());
        $mailbox->delete();

        return back()->with('success', 'Your mailbox is disconnected.');
    }

    private function available(): bool
    {
        return config('services.zoho_mail.connect_client_id') && config('services.zoho_mail.connect_client_secret');
    }

    private function accountsUrl(string $path): string
    {
        return rtrim(config('services.zoho_mail.accounts_url'), '/').$path;
    }
}
