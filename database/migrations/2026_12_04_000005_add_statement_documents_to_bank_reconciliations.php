<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('bank_reconciliations')) return;
        Schema::table('bank_reconciliations', function (Blueprint $table): void {
            if (! Schema::hasColumn('bank_reconciliations', 'statement_source')) $table->string('statement_source')->nullable()->after('notes');
            if (! Schema::hasColumn('bank_reconciliations', 'statement_document_path')) $table->string('statement_document_path')->nullable()->after('statement_source');
            if (! Schema::hasColumn('bank_reconciliations', 'statement_document_original_name')) $table->string('statement_document_original_name')->nullable()->after('statement_document_path');
            if (! Schema::hasColumn('bank_reconciliations', 'statement_document_mime_type')) $table->string('statement_document_mime_type', 100)->nullable()->after('statement_document_original_name');
            if (! Schema::hasColumn('bank_reconciliations', 'statement_document_size')) $table->unsignedBigInteger('statement_document_size')->nullable()->after('statement_document_mime_type');
            if (! Schema::hasColumn('bank_reconciliations', 'statement_document_uploaded_by')) $table->foreignId('statement_document_uploaded_by')->nullable()->after('statement_document_size')->constrained('users')->nullOnDelete();
            if (! Schema::hasColumn('bank_reconciliations', 'statement_document_uploaded_at')) $table->timestamp('statement_document_uploaded_at')->nullable()->after('statement_document_uploaded_by');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('bank_reconciliations')) return;
        Schema::table('bank_reconciliations', function (Blueprint $table): void {
            foreach (['statement_document_uploaded_at', 'statement_document_uploaded_by', 'statement_document_size', 'statement_document_mime_type', 'statement_document_original_name', 'statement_document_path', 'statement_source'] as $column) {
                if (Schema::hasColumn('bank_reconciliations', $column)) $table->dropColumn($column);
            }
        });
    }
};
