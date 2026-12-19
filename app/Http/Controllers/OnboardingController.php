<?php

namespace App\Http\Controllers;

use App\Actions\InstallSeedData;
use App\Models\BusinessProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    private const STEPS = ['business', 'clients', 'offer', 'voice', 'tenders'];

    /** Fields typed as one item per line in the form, stored as JSON arrays. */
    private const LIST_FIELDS = [
        'services', 'target_industries', 'target_regions', 'do_not_contact',
        'competitors', 'tender_sources', 'certifications',
    ];

    public function show(Request $request, InstallSeedData $install): Response
    {
        $this->authorizeAdmin($request);

        $profile = BusinessProfile::current();

        // A fresh install may never have run db:seed. Idempotent, so only skipped once onboarded.
        if (! $profile->isOnboarded()) {
            $install->essentials();
        }

        return Inertia::render('onboarding/index', [
            'profile'   => $this->present($profile),
            'completed' => $profile->isOnboarded(),
        ]);
    }

    public function update(Request $request, string $step): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(in_array($step, self::STEPS, true), 404);

        $data = $request->validate($this->rules($step, $request));

        BusinessProfile::current()->update($this->normalize($data));

        return back();
    }

    public function complete(Request $request, InstallSeedData $install): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $request->validate(['install_templates' => ['nullable', 'boolean']]);

        $profile = BusinessProfile::current();
        $missing = $profile->missingForOnboarding();

        if ($missing !== []) {
            $names = array_map(fn ($f) => Str::of($f)->replace('_', ' ')->lower()->toString(), $missing);

            return back()->withErrors(['complete' => 'Fill in these before finishing: '.implode(', ', $names).'.']);
        }

        $profile->forceFill([
            'onboarding_completed_at' => now(),
            'completed_by'            => $request->user()->id,
        ])->save();

        if ($request->boolean('install_templates')) {
            $install->handle();
        }

        return redirect()->route('web.dashboard')->with('success', 'Your business profile is saved. Agents can now use it.');
    }

    private function authorizeAdmin(Request $request): void
    {
        // Role check rather than a permission: a brand-new super admin has no
        // permissions until the role seeder has run.
        abort_unless($request->user()?->hasAnyRole(['super-admin', 'admin']), 403);
    }

    private function rules(string $step, Request $request): array
    {
        $text = fn (bool $required = false, int $max = 3000) => [$required ? 'required' : 'nullable', 'string', 'max:'.$max];

        return match ($step) {
            'business' => [
                'business_name'   => $text(true, 255),
                'description'     => $text(true),
                'services'        => $text(true),
                'differentiators' => $text(),
            ],
            'clients' => [
                'ideal_client'      => $text(true),
                'target_industries' => $text(),
                'target_regions'    => $text(true),
                'buying_signals'    => $text(),
            ],
            'offer' => [
                'pricing_currency'     => ['required', 'string', 'size:3'],
                'pricing_min'          => ['nullable', 'numeric', 'min:0'],
                'pricing_max'          => array_merge(
                    ['nullable', 'numeric', 'min:0'],
                    $request->filled('pricing_min') ? ['gte:pricing_min'] : []
                ),
                'typical_project_size' => $text(),
            ],
            'voice' => [
                'tone_of_voice'   => $text(true),
                'email_signature' => $text(true, 1000),
                'sending_domain'  => ['nullable', 'string', 'max:255'],
                'do_not_contact'  => $text(),
                'competitors'     => $text(),
            ],
            'tenders' => [
                'tenders_enabled'  => ['required', 'boolean'],
                'tender_sources'   => $text(),
                'certifications'   => $text(),
                'tender_min_value' => ['nullable', 'numeric', 'min:0'],
                'tender_max_value' => array_merge(
                    ['nullable', 'numeric', 'min:0'],
                    $request->filled('tender_min_value') ? ['gte:tender_min_value'] : []
                ),
                'bid_notes'        => $text(),
            ],
        };
    }

    /** Turn one-per-line text into arrays and uppercase the currency. */
    private function normalize(array $data): array
    {
        foreach (self::LIST_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = collect(preg_split('/\R/', (string) $data[$field]))
                    ->map(fn ($line) => trim($line))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            }
        }

        if (isset($data['pricing_currency'])) {
            $data['pricing_currency'] = Str::upper($data['pricing_currency']);
        }

        return $data;
    }

    /** Profile as plain strings for the form (lists become one item per line). */
    private function present(BusinessProfile $profile): array
    {
        $out = [];

        foreach ($profile->getAttributes() as $key => $_) {
            $value = $profile->{$key};

            $out[$key] = match (true) {
                in_array($key, self::LIST_FIELDS, true) => implode("\n", $value ?? []),
                $key === 'tenders_enabled'              => (bool) $value,
                default                                  => $value === null ? '' : (string) $value,
            };
        }

        return $out;
    }
}
