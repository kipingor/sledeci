<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use App\Services\Zoho\ZohoMailClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** The outreach agent's switches. Its knowledge of the business stays in the business profile. */
class OutreachAgentSettingsController extends Controller
{
    private const LISTS = ['target_industries', 'target_regions', 'do_not_contact'];

    public function edit(AiClientInterface $ai, ZohoMailClient $zoho): Response
    {
        $profile = BusinessProfile::current();

        return Inertia::render('settings/outreach-agent', [
            'settings' => $profile->only([
                'outreach_enabled', 'ideal_client', 'buying_signals', 'tone_of_voice', 'email_signature',
                'outreach_daily_prospects', 'outreach_daily_sends', ...self::LISTS,
            ]),
            'missing' => array_values(array_diff(
                array_unique([...$profile->missingFor('prospector'), ...$profile->missingFor('outreach')]),
                ['outreach_enabled'],
            )),
            'aiConfigured' => ! $ai instanceof NullOpenAIClient,
            'zohoConnected' => $zoho->configured(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'outreach_enabled' => 'required|boolean',
            'ideal_client' => 'nullable|string|max:3000',
            'buying_signals' => 'nullable|string|max:3000',
            'tone_of_voice' => 'nullable|string|max:3000',
            'email_signature' => 'nullable|string|max:1000',
            'outreach_daily_prospects' => 'required|integer|min:1|max:30',
            'outreach_daily_sends' => 'required|integer|min:1|max:30',
            ...array_fill_keys(self::LISTS, 'array|max:200'),
            ...array_fill_keys(array_map(fn ($l) => "{$l}.*", self::LISTS), 'nullable|string|max:120'),
        ]);
        foreach (self::LISTS as $list) {
            $data[$list] = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $data[$list] ?? [])));
        }
        BusinessProfile::current()->update($data);

        return back()->with('success', 'Outreach agent settings saved.');
    }

    /** Prove that Zoho can send, with an email to the signed-in admin. */
    public function test(Request $request, ZohoMailClient $zoho): RedirectResponse
    {
        try {
            $zoho->send($request->user()->email, 'Sledeci test email', 'Zoho Mail is connected. Sledeci can send your outreach emails.')->throw();
        } catch (Throwable $e) {
            Log::warning('Zoho test email failed', ['error' => $e->getMessage()]);

            return back()->with('error', 'Zoho did not send the test email. Check that the token has the ZohoMail.messages.CREATE permission and that the account ID is right.');
        }

        return back()->with('success', "Test email sent to {$request->user()->email}.");
    }
}
