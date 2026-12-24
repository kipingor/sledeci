<?php

namespace App\Support;

use App\Models\BusinessProfile;
use App\Models\CompanySetting;
use Illuminate\Support\Str;

/** What the public website says: the company's own details, or the standard Sledeci pages. */
class PublicSite
{
    /** The template visitors see. A new install keeps the standard pages until onboarding is finished. */
    public static function template(): string
    {
        return BusinessProfile::onboarded()
            ? (CompanySetting::current()->homepage_template ?: 'default')
            : 'default';
    }

    /**
     * Company content for the public pages, or null for the standard Sledeci pages.
     * Only list profile fields that visitors may read: ideal client, pricing, competitors
     * and bidding notes are for the agents and must stay out.
     *
     * @return array<string, mixed>|null
     */
    public static function company(?string $template = null): ?array
    {
        if (($template ?? self::template()) === 'default') {
            return null;
        }

        $settings = CompanySetting::current();
        $profile = BusinessProfile::current();

        // Installing fills company_name with the app's name, so that value does not count as an answer.
        $name = $settings->company_name === config('app.name') ? null : $settings->company_name;

        return [
            'name' => $name ?: $profile->business_name ?: config('app.name'),
            'headline' => $settings->homepage_headline,
            'intro' => $settings->homepage_intro ?: Str::limit((string) $profile->description, 300, preserveWords: true),
            'description' => $profile->description,
            'services' => $profile->services ?? [],
            'differentiators' => $profile->differentiators,
            'industries' => $profile->target_industries ?? [],
            'regions' => $profile->target_regions ?? [],
            'email' => $settings->company_email,
            'phone' => $settings->company_phone,
            'address' => collect([$settings->company_address, $settings->company_city])->filter()->implode(', ') ?: null,
        ];
    }
}
