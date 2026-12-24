<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            // No foreign keys: payroll also installs without the accounting package.
            $table->unsignedBigInteger('journal_entry_id')->nullable()->comment('Ledger entry for the approved payroll');
            $table->unsignedBigInteger('payment_journal_entry_id')->nullable()->comment('Ledger entry for the salaries paid');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn(['journal_entry_id', 'payment_journal_entry_id']);
        });
    }
};
