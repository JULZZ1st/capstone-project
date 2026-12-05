<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['contributions', 'cash_disbursement_payments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'cheque_status_document_path')) $table->string('cheque_status_document_path')->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_document_original_name')) $table->string('cheque_status_document_original_name')->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_document_mime_type')) $table->string('cheque_status_document_mime_type', 100)->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_document_size')) $table->unsignedBigInteger('cheque_status_document_size')->nullable();
                if (! Schema::hasColumn($tableName, 'cheque_status_document_uploaded_by')) {
                    $table->unsignedBigInteger('cheque_status_document_uploaded_by')->nullable();
                    $table->foreign('cheque_status_document_uploaded_by', 'cs_status_doc_user_fk_'.$tableName)->references('id')->on('users')->nullOnDelete();
                }
                if (! Schema::hasColumn($tableName, 'cheque_status_document_uploaded_at')) $table->timestamp('cheque_status_document_uploaded_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['cash_disbursement_payments', 'contributions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (Schema::hasColumn($tableName, 'cheque_status_document_uploaded_by')) {
                    $table->dropForeign([$tableName.'_cheque_status_document_uploaded_by_foreign']);
                    $table->dropColumn('cheque_status_document_uploaded_by');
                }
                foreach (['cheque_status_document_uploaded_at', 'cheque_status_document_size', 'cheque_status_document_mime_type', 'cheque_status_document_original_name', 'cheque_status_document_path'] as $column) {
                    if (Schema::hasColumn($tableName, $column)) $table->dropColumn($column);
                }
            });
        }
    }
};
