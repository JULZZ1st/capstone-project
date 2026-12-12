<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cashbook_adjusting_entries')) {
            if (! Schema::hasIndex('cashbook_adjusting_entries', ['workspace_id', 'bank_account', 'transaction_date'])) {
                Schema::table('cashbook_adjusting_entries', function (Blueprint $table): void {
                    $table->index(['workspace_id', 'bank_account', 'transaction_date'], 'cashbook_workspace_account_date_idx');
                });
            }

            return;
        }

        Schema::create('cashbook_adjusting_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('bank_account')->nullable();
            $table->date('transaction_date');
            $table->string('reference_number', 100);
            $table->string('description', 255);
            $table->text('explanation');
            $table->string('direction', 20);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->index(['workspace_id', 'bank_account', 'transaction_date'], 'cashbook_workspace_account_date_idx');
            $table->unique(['workspace_id', 'reference_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashbook_adjusting_entries');
    }
};
