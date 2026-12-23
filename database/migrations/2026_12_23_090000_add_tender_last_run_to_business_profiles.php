<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            // How the tender agent's latest run went, for the dashboard note: {status, at, checked}.
            $table->json('tender_last_run')->nullable()->after('tender_min_days');
        });

        // Runs before this column existed: the last tender the agent stored shows when it last worked.
        if ($last = DB::table('tenders')->where('source', 'ppip')->max('created_at')) {
            DB::table('business_profiles')->update(['tender_last_run' => json_encode([
                'status' => 'ok', 'at' => Carbon::parse($last)->toIso8601String(),
            ])]);
        }
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn('tender_last_run');
        });
    }
};
