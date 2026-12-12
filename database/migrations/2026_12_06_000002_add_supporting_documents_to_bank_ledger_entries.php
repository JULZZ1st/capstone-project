<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bank_ledger_entries')) {
            return;
        }

        Schema::table('bank_ledger_entries', function (Blueprint $table): void {
            if (! Schema::hasColumn('bank_ledger_entries', 'supporting_document_path')) {
                $table->string('supporting_document_path')->nullable();
            }
            if (! Schema::hasColumn('bank_ledger_entries', 'supporting_document_original_name')) {
                $table->string('supporting_document_original_name')->nullable();
            }
            if (! Schema::hasColumn('bank_ledger_entries', 'supporting_document_mime_type')) {
                $table->string('supporting_document_mime_type', 100)->nullable();
            }
            if (! Schema::hasColumn('bank_ledger_entries', 'supporting_document_size')) {
                $table->unsignedBigInteger('supporting_document_size')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('bank_ledger_entries')) {
            return;
        }

        Schema::table('bank_ledger_entries', function (Blueprint $table): void {
            foreach (['supporting_document_size', 'supporting_document_mime_type', 'supporting_document_original_name', 'supporting_document_path'] as $column) {
                if (Schema::hasColumn('bank_ledger_entries', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
