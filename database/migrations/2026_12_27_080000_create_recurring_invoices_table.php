<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name'); // what the client calls it, e.g. "example.co.ke domain and hosting"
            $table->json('lines');
            $table->string('currency', 3);
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedTinyInteger('months');
            $table->date('starts_on'); // registration day; every expiry date is counted from it
            $table->date('renews_on')->index(); // end of the last period that has an invoice
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('recurring_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->date('expires_on')->nullable()->index(); // renewal invoices only: the day the service runs out unless this is paid
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recurring_invoice_id');
            $table->dropIndex(['expires_on']);
            $table->dropColumn('expires_on');
        });
        Schema::dropIfExists('recurring_invoices');
    }
};
