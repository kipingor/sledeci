<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('opening_balance', 18, 2);
            $table->decimal('closing_balance', 18, 2);
            $table->string('file_name')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['account_id', 'ends_on']);
        });

        // Statement lines and ledger lines that are the same money. Both sides add up to the same amount.
        Schema::create('bank_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete(); // the difference, if one was posted
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();                 // null = matched automatically
            $table->timestamps();
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_match_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('description', 500);
            $table->string('reference')->nullable();
            $table->decimal('amount', 18, 2); // money in is positive, money out is negative
            $table->timestamps();

            $table->index('date');
        });

        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->foreignId('bank_match_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entry_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_match_id'));
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_matches');
        Schema::dropIfExists('bank_statements');
    }
};
