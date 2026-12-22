<?php

namespace App\Services\Branding;

use App\Models\CompanySetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Logo and theme operations shared by onboarding.
 *
 * Everything is stored on CompanySetting, which already feeds the PDFs
 * (documentCompany()) and the app palette (brandPalette()). CompanySetting
 * clears its own cache whenever it is saved, so a change shows immediately.
 */
class BrandingService
{
    public function __construct(private LogoColorExtractor $extractor) {}

    /** Current branding, shaped for the onboarding page. */
    public function state(): array
    {
        $settings = CompanySetting::current();

        return [
            'has_logo'        => (bool) $settings->company_logo_path,
            'logo_url'        => $settings->logoUrl(),
            'theme_chosen'    => filled($settings->brand_primary),
            'theme_from_logo' => $settings->theme_from_logo,
            'brand_primary'   => $settings->brand_primary,
            'brand_secondary' => $settings->brand_secondary,
            'brand_accent'    => $settings->brand_accent,
        ];
    }

    /** Save a new logo, replacing any previous one. Colours are chosen in a separate step. */
    public function storeLogo(UploadedFile $file): void
    {
        $settings = CompanySetting::current();

        if ($settings->company_logo_path) {
            Storage::disk('public')->delete($settings->company_logo_path);
        }

        $settings->update(['company_logo_path' => $file->store('logos', 'public')]);
    }

    /** Take the theme from the logo. Returns false if there is no logo or no colours could be read. */
    public function matchLogo(): bool
    {
        $settings = CompanySetting::current();
        $path = $settings->company_logo_path;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return false;
        }

        $palette = $this->extractor->extract(Storage::disk('public')->path($path));
        if (! $palette) {
            return false;
        }

        $settings->update([
            'theme_from_logo' => true,
            'brand_primary'   => $palette['primary'],
            'brand_secondary' => $palette['secondary'],
            'brand_accent'    => $palette['accent'],
        ]);

        return true;
    }

    /** Use the owner's own colours. Hex values are #RRGGBB. */
    public function setCustom(string $primary, string $secondary, ?string $accent = null): void
    {
        CompanySetting::current()->update([
            'theme_from_logo' => false,
            'brand_primary'   => strtoupper($primary),
            'brand_secondary' => strtoupper($secondary),
            'brand_accent'    => strtoupper($accent ?: $primary),
        ]);
    }

    /** Remove the logo. Colours taken from it are cleared too, like the settings page does. */
    public function removeLogo(): void
    {
        $settings = CompanySetting::current();

        if ($settings->company_logo_path) {
            Storage::disk('public')->delete($settings->company_logo_path);
        }

        $updates = ['company_logo_path' => null];

        if ($settings->theme_from_logo !== false) {
            $updates += ['brand_primary' => null, 'brand_secondary' => null, 'brand_accent' => null];
        }

        $settings->update($updates);
    }
}