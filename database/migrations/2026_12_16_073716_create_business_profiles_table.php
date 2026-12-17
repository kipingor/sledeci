<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('business_profiles', function (Blueprint $table) {
             $table->id();
 
            // 1. The business
            $table->string('business_name')->nullable();
            $table->text('description')->nullable();
            $table->json('services')->nullable();
            $table->text('differentiators')->nullable();
 
            // 2. Ideal clients
            $table->text('ideal_client')->nullable();
            $table->json('target_industries')->nullable();
            $table->json('target_regions')->nullable();
            $table->text('buying_signals')->nullable();
 
            // 3. Offer and pricing
            $table->string('pricing_currency', 3)->default('KES');
            $table->decimal('pricing_min', 14, 2)->nullable();
            $table->decimal('pricing_max', 14, 2)->nullable();
            $table->text('typical_project_size')->nullable();
 
            // 4. Voice and outreach rules
            $table->text('tone_of_voice')->nullable();
            $table->text('email_signature')->nullable();
            $table->string('sending_domain')->nullable();
            $table->json('do_not_contact')->nullable();
            $table->json('competitors')->nullable();
 
            // 5. Tenders
            $table->boolean('tenders_enabled')->default(false);
            $table->json('tender_sources')->nullable();
            $table->json('certifications')->nullable();
            $table->decimal('tender_min_value', 14, 2)->nullable();
            $table->decimal('tender_max_value', 14, 2)->nullable();
            $table->text('bid_notes')->nullable();
 
            $table->timestamp('onboarding_completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('business_profiles');
    }
};
