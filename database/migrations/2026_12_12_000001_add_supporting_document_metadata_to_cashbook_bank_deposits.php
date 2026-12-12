<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cashbook_bank_deposits')) return;

        Schema::table('cashbook_bank_deposits', function (Blueprint $table): void {
            if (! Schema::hasColumn('cashbook_bank_deposits', 'supporting_document_original_name')) $table->string('supporting_document_original_name')->nullable()->after('supporting_document_path');
            if (! Schema::hasColumn('cashbook_bank_deposits', 'supporting_document_mime_type')) $table->string('supporting_document_mime_type', 100)->nullable()->after('supporting_document_original_name');
            if (! Schema::hasColumn('cashbook_bank_deposits', 'supporting_document_size')) $table->unsignedBigInteger('supporting_document_size')->nullable()->after('supporting_document_mime_type');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('cashbook_bank_deposits')) return;

        Schema::table('cashbook_bank_deposits', function (Blueprint $table): void {
            foreach (['supporting_document_size', 'supporting_document_mime_type', 'supporting_document_original_name'] as $column) {
                if (Schema::hasColumn('cashbook_bank_deposits', $column)) $table->dropColumn($column);
            }
        });
    }
};
