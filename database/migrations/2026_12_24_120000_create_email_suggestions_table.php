<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('zoho_message_id', 64)->unique();
            $table->string('status', 20)->index(); // see EmailSuggestion::STATUSES
            // Everything below stays empty for emails that are not leads.
            $table->string('direction', 10)->nullable(); // inbound | outbound
            $table->string('mailbox')->nullable();
            $table->string('contact_email')->nullable()->index();
            $table->string('contact_name')->nullable();
            $table->string('contact_company')->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->string('subject')->nullable();
            $table->longText('body')->nullable();
            $table->string('title')->nullable();
            $table->text('summary')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('message_at')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('business_profiles', function (Blueprint $table) {
            $table->boolean('email_leads_enabled')->default(false);
            $table->json('email_leads_last_run')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn(['email_leads_enabled', 'email_leads_last_run']);
        });
        Schema::dropIfExists('email_suggestions');
    }
};
