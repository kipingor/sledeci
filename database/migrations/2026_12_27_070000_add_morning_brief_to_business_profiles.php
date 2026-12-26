<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->boolean('morning_brief_enabled')->default(true);
            $table->json('morning_brief')->nullable(); // when the last one ran and what it said to start with
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn(['morning_brief_enabled', 'morning_brief']);
        });
    }
};
