<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('company');
            $table->string('website');
            $table->string('domain')->unique();
            $table->string('source', 20); // osm | manual
            $table->string('status', 20)->default('researching')->index(); // see Prospect::STATUSES
            $table->unsignedTinyInteger('fit_score')->nullable();
            $table->json('fit_reasons')->nullable();
            $table->json('signals')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_role')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('email_source', 20)->nullable(); // website | manual
            $table->timestamps();
        });

        Schema::create('prospect_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step');
            $table->string('subject');
            $table->text('body');
            $table->string('status', 20)->default('draft'); // draft | unconfirmed | sent
            $table->timestamp('due_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['prospect_id', 'step']);
        });

        Schema::table('business_profiles', function (Blueprint $table) {
            $table->boolean('outreach_enabled')->default(false);
            $table->unsignedSmallInteger('outreach_daily_prospects')->default(10);
            $table->unsignedSmallInteger('outreach_daily_sends')->default(10);
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn(['outreach_enabled', 'outreach_daily_prospects', 'outreach_daily_sends']);
        });
        Schema::dropIfExists('prospect_emails');
        Schema::dropIfExists('prospects');
    }
};
