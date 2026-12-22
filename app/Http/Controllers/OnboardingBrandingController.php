<?php

namespace App\Http\Controllers;

use App\Services\Branding\BrandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Logo upload and theme choice during onboarding.
 *
 * Kept separate from OnboardingController and outside the onboarding.complete
 * middleware (these routes are needed before onboarding is finished).
 * After onboarding the same things are done on settings/company.
 */
class OnboardingBrandingController extends Controller
{
    private const HEX = ['regex:/^#[0-9A-Fa-f]{6}$/'];

    public function __construct(private BrandingService $branding)
    {
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $this->branding->storeLogo($request->file('logo'));

        return back()->with('success', 'Logo uploaded. Now choose how to colour your theme.');
    }

    public function theme(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'mode'            => ['required', Rule::in(['logo', 'custom'])],
            'brand_primary'   => array_merge(['required_if:mode,custom', 'nullable', 'string'], self::HEX),
            'brand_secondary' => array_merge(['required_if:mode,custom', 'nullable', 'string'], self::HEX),
            'brand_accent'    => array_merge(['nullable', 'string'], self::HEX),
        ]);

        if ($data['mode'] === 'logo') {
            if (! $this->branding->matchLogo()) {
                return back()->withErrors([
                    'theme' => 'Could not read colours from the logo. Upload a different logo, or choose your own colours.',
                ]);
            }
        } else {
            $this->branding->setCustom($data['brand_primary'], $data['brand_secondary'], $data['brand_accent'] ?? null);
        }

        return back()->with('success', 'Theme updated.');
    }

    public function destroyLogo(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $this->branding->removeLogo();

        return back()->with('success', 'Logo removed.');
    }

    private function authorizeAdmin(Request $request): void
    {
        // Role check, same as OnboardingController: a new super admin has no permissions yet.
        abort_unless($request->user()?->hasAnyRole(['super-admin', 'admin']), 403);
    }
}
