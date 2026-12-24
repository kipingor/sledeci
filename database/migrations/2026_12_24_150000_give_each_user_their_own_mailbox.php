<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('address')->nullable();
            // Both empty for the mailbox in the server's .env file.
            $table->string('zoho_account_id', 64)->nullable();
            $table->text('refresh_token')->nullable(); // encrypted
            $table->boolean('leads_enabled')->default(false);
            $table->json('leads_last_run')->nullable();
            $table->timestamps();
        });
        Schema::table('email_suggestions', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->cascadeOnDelete(); // whose mailbox it came from
            $table->dropUnique(['zoho_message_id']);
            $table->unique(['user_id', 'zoho_message_id']);
        });
        Schema::table('emails', function (Blueprint $table) {
            // Cascade, not null: null would show a leaver's private mail to everyone.
            $table->foreignId('private_to')->nullable()->constrained('users')->cascadeOnDelete();
        });

        // So far there was one mailbox, the business owner's (see BusinessProfile::agentOwner).
        $profile = DB::table('business_profiles')->first();
        $owner = DB::table('users')->where('id', $profile?->completed_by)->value('id') ?? DB::table('users')->min('id');
        if ($owner) {
            DB::table('email_suggestions')->update(['user_id' => $owner]);
            DB::table('emails')->whereNotNull('metadata->zoho_message_id')->update(['private_to' => $owner]);
            if ($profile?->email_leads_enabled) {
                DB::table('mailboxes')->insert([
                    'user_id' => $owner, 'leads_enabled' => true, 'leads_last_run' => $profile->email_leads_last_run,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn(['email_leads_enabled', 'email_leads_last_run']);
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->boolean('email_leads_enabled')->default(false);
            $table->json('email_leads_last_run')->nullable();
        });
        // The shared version cannot keep people's mail apart, so everything private goes.
        DB::table('emails')->whereNotNull('private_to')->delete();
        DB::table('email_suggestions')->delete();
        Schema::table('emails', fn (Blueprint $table) => $table->dropConstrainedForeignId('private_to'));
        Schema::table('email_suggestions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id', 'zoho_message_id']);
            $table->dropColumn('user_id');
            $table->unique('zoho_message_id');
        });
        Schema::dropIfExists('mailboxes');
    }
};
