<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->string('homepage_template', 32)->default('default')->after('theme_from_logo');
            $table->boolean('homepage_match_theme')->default(true)->after('homepage_template');
            $table->string('homepage_headline')->nullable()->after('homepage_match_theme');
            $table->text('homepage_intro')->nullable()->after('homepage_headline');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn(['homepage_template', 'homepage_match_theme', 'homepage_headline', 'homepage_intro']);
        });
    }
};
