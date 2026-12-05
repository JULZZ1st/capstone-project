<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cashbook_bank_deposits')) {
            Schema::create('cashbook_bank_deposits', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->date('deposit_date');
                $table->decimal('amount', 12, 2);
                $table->string('reference_number', 100);
                $table->string('bank_account', 150);
                $table->text('remarks')->nullable();
                $table->string('supporting_document_path')->nullable();
                $table->timestamps();
                $table->unique(['workspace_id', 'reference_number']);
                $table->index(['workspace_id', 'bank_account', 'deposit_date'], 'cashbook_deposits_account_date_idx');
            });
        }

        if (Schema::hasTable('cashbook_bank_deposits') && ! Schema::hasIndex('cashbook_bank_deposits', ['workspace_id', 'bank_account', 'deposit_date'])) {
            Schema::table('cashbook_bank_deposits', function (Blueprint $table): void {
                $table->index(['workspace_id', 'bank_account', 'deposit_date'], 'cashbook_deposits_account_date_idx');
            });
        }

        if (! Schema::hasTable('cashbook_certifications')) {
            Schema::create('cashbook_certifications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('year');
                $table->unsignedTinyInteger('month');
                $table->string('status', 30)->default('draft');
                $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('submitted_at')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('returned_at')->nullable();
                $table->text('remarks')->nullable();
                $table->string('treasurer_name')->nullable();
                $table->date('certification_date')->nullable();
                $table->timestamps();
                $table->unique(['workspace_id', 'year', 'month']);
                $table->index(['workspace_id', 'status']);
            });
        }

        if (! Schema::hasColumn('cashbook_adjusting_entries', 'adjustment_type')) {
            Schema::table('cashbook_adjusting_entries', function (Blueprint $table): void {
                $table->string('adjustment_type', 40)->default('manual')->after('direction');
                $table->string('evidence_path')->nullable()->after('amount');
            });
        }

        if (! Schema::hasColumn('bank_ledger_entries', 'cashbook_bank_deposit_id')) {
            Schema::table('bank_ledger_entries', function (Blueprint $table): void {
                $table->foreignId('cashbook_bank_deposit_id')->nullable()->after('matched_contribution_id')->unique()->constrained('cashbook_bank_deposits')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bank_ledger_entries', 'cashbook_bank_deposit_id')) {
            Schema::table('bank_ledger_entries', function (Blueprint $table): void {
                $table->dropForeign(['cashbook_bank_deposit_id']);
                $table->dropUnique(['cashbook_bank_deposit_id']);
                $table->dropColumn('cashbook_bank_deposit_id');
            });
        }
        Schema::dropIfExists('cashbook_certifications');
        Schema::dropIfExists('cashbook_bank_deposits');
        if (Schema::hasColumn('cashbook_adjusting_entries', 'adjustment_type')) {
            Schema::table('cashbook_adjusting_entries', function (Blueprint $table): void {
                $table->dropColumn(['adjustment_type', 'evidence_path']);
            });
        }
    }
};
