<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            // Shown on invoices and proposals so clients can pay directly.
            $table->string('bank_name')->nullable();
            $table->string('bank_branch')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_no')->nullable();
            $table->string('bank_swift')->nullable();
            $table->string('mpesa_paybill')->nullable();
            $table->string('mpesa_account')->nullable();
            $table->string('mpesa_till')->nullable();

            // Paystack online checkout (cards, M-Pesa, Airtel Money).
            $table->boolean('paystack_enabled')->default(false);
            $table->string('paystack_public_key')->nullable();
            $table->text('paystack_secret_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn([
                'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no', 'bank_swift',
                'mpesa_paybill', 'mpesa_account', 'mpesa_till',
                'paystack_enabled', 'paystack_public_key', 'paystack_secret_key',
            ]);
        });
    }
};
