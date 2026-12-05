<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['contributions', 'cash_disbursement_payments'] as $tableName) {
            if (! Schema::hasTable($tableName)) continue;
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'cheque_status')) $table->string('cheque_status', 40)->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_date')) $table->date('cheque_status_date')->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_reference')) $table->string('cheque_status_reference')->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_explanation')) $table->text('cheque_status_explanation')->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_updated_by')) $table->foreignId('cheque_status_updated_by')->nullable()->constrained('users')->nullOnDelete();
                if (! Schema::hasColumn($tableName, 'cheque_status_updated_at')) $table->timestamp('cheque_status_updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['contributions', 'cash_disbursement_payments'] as $tableName) {
            if (! Schema::hasTable($tableName)) continue;
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                foreach (['cheque_status_updated_at', 'cheque_status_updated_by', 'cheque_status_explanation', 'cheque_status_reference', 'cheque_status_date', 'cheque_status'] as $column) {
                    if (Schema::hasColumn($tableName, $column)) $table->dropColumn($column);
                }
            });
        }
    }
};
