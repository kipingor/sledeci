<?php

namespace App\Support;

/**
 * Brand colour variables ($brandColor, $brandDark, …) for PDF and email views.
 * Shared through a view composer: a Blade @include cannot set variables in its parent view.
 */
class DocumentTheme
{
    /** Views that use the variables. */
    public const VIEWS = ['pdf.*', 'emails.invoice', 'emails.proposal', 'emails.workflow-email'];

    /** @return array<string, ?string> */
    public static function vars(array $company): array
    {
        $brandColor = $company['brand_color'] ?? '#F59E0B';

        return [
            'brandColor' => $brandColor,
            'brandDark' => $company['brand_dark'] ?? '#111827',
            'brandAccent' => $company['brand_accent'] ?? $brandColor,
            'brandOnDark' => $company['brand_on_dark'] ?? '#FFFFFF',
            'brandOnDarkMuted' => $company['brand_on_dark_muted'] ?? '#9CA3AF',
            'brandOnPrimary' => $company['brand_on_primary'] ?? '#FFFFFF',
            'brandSoft' => $company['brand_soft'] ?? '#FFFBEB',
            'brandBorder' => $company['brand_border'] ?? '#FCD34D',
            'brandSoftText' => $company['brand_soft_text'] ?? '#92400E',
            'brandLogoUri' => $company['logo_data_uri'] ?? null,
            'brandLogoUrl' => $company['logo_url'] ?? null,
        ];
    }
}
