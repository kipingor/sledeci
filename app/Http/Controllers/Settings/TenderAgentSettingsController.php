<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Services\AI\AiClientInterface;
use App\Services\AI\NullOpenAIClient;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The tender agent's switches. Its knowledge of the business stays in the business profile. */
class TenderAgentSettingsController extends Controller
{
    public function edit(AiClientInterface $ai): Response
    {
        $profile = BusinessProfile::current();

        return Inertia::render('settings/tender-agent', [
            'settings' => $profile->only([
                'tenders_enabled', 'services', 'target_industries', 'certifications',
                'tender_daily_limit', 'tender_min_days', 'bid_notes',
            ]),
            'missing' => array_values(array_diff($profile->missingFor('tender'), ['tenders_enabled'])),
            'aiConfigured' => ! $ai instanceof NullOpenAIClient,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'tenders_enabled' => 'required|boolean',
            'services' => 'array|max:30',
            'services.*' => 'nullable|string|max:120',
            'target_industries' => 'array|max:30',
            'target_industries.*' => 'nullable|string|max:120',
            'certifications' => 'array|max:30',
            'certifications.*' => 'nullable|string|max:120',
            'tender_daily_limit' => 'required|integer|min:1|max:50',
            'tender_min_days' => 'required|integer|min:0|max:60',
            'bid_notes' => 'nullable|string|max:2000',
        ]);

        $profile = BusinessProfile::current();
        foreach (['services', 'target_industries', 'certifications'] as $list) {
            $data[$list] = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $data[$list] ?? [])));
        }
        // PPIP is the only source today; the agent's readiness check needs one listed.
        if (empty($profile->tender_sources)) {
            $data['tender_sources'] = ['PPIP (tenders.go.ke)'];
        }

        $profile->update($data);

        return back()->with('success', 'Tender agent settings saved.');
    }
}
