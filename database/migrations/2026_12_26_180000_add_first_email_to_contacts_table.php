<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('ai_email_subject')->nullable()->after('ai_email_draft');
            $table->timestamp('email_sent_at')->nullable()->after('ai_email_subject');
        });
        // The status alone cannot tell: it moves on to "converted" and the like.
        DB::table('contacts')->where('follow_up_count', '>', 0)->update(['email_sent_at' => DB::raw('last_contact_at')]);
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn(['ai_email_subject', 'email_sent_at']));
    }
};
