<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** New installs get a website about their own business. Installs already in use keep what they have. */
    public function up(): void
    {
        if (DB::table('business_profiles')->whereNotNull('onboarding_completed_at')->exists()) {
            return;
        }

        DB::table('company_settings')->where('homepage_template', 'default')->update(['homepage_template' => 'business']);
        \App\Models\CompanySetting::clearCache();
    }

    public function down(): void
    {
        // Nothing to undo: the template is an ordinary setting.
    }
};
