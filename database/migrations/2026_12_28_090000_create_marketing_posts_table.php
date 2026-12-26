<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_posts', function (Blueprint $table) {
            $table->id();
            $table->text('body');
            $table->string('status')->default('draft')->index(); // draft, posted, skipped
            $table->timestamps();
        });
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->boolean('marketing_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_posts');
        Schema::table('business_profiles', function (Blueprint $table) {
            $table->dropColumn('marketing_enabled');
        });
    }
};
