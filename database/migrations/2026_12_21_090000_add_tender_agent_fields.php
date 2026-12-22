<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            // found = picked by the tender agent, waiting for Pursue/Dismiss.
            $table->enum('status', ['found', 'dismissed', 'reviewing', 'drafting', 'submitted', 'won', 'lost', 'withdrawn'])
                ->default('reviewing')->change();
            $table->string('source')->nullable()->after('issuer');
            $table->string('external_ref')->nullable()->unique()->after('source');
            $table->string('source_url')->nullable()->after('external_ref');
            $table->unsignedTinyInteger('fit_score')->nullable()->after('estimated_value');
            $table->json('fit_reasons')->nullable()->after('fit_score');
        });

        Schema::table('business_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('tender_daily_limit')->default(10)->after('tender_max_value');
            $table->unsignedSmallInteger('tender_min_days')->default(5)->after('tender_daily_limit');
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn(['tender_daily_limit', 'tender_min_days']);
        });

        Schema::table('tenders', function (Blueprint $table) {
            $table->dropUnique(['external_ref']);
            $table->dropColumn(['source', 'external_ref', 'source_url', 'fit_score', 'fit_reasons']);
            $table->enum('status', ['reviewing', 'drafting', 'submitted', 'won', 'lost', 'withdrawn'])
                ->default('reviewing')->change();
        });
    }
};
