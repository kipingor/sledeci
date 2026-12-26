<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->string('title')->nullable()->after('lead_id');
        });
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->boolean('proposals_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn('title');
        });
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn('proposals_enabled');
        });
    }
};
