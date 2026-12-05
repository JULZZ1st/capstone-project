<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cashbook_bank_deposits') && ! Schema::hasColumn('cashbook_bank_deposits', 'source_contribution_id')) {
            Schema::table('cashbook_bank_deposits', function (Blueprint $table): void {
                $table->foreignId('source_contribution_id')->nullable()->after('created_by')->constrained('contributions')->nullOnDelete();
                $table->index(['workspace_id', 'source_contribution_id'], 'cashbook_deposits_source_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cashbook_bank_deposits') && Schema::hasColumn('cashbook_bank_deposits', 'source_contribution_id')) {
            Schema::table('cashbook_bank_deposits', function (Blueprint $table): void {
                $table->dropForeign(['source_contribution_id']);
                $table->dropIndex('cashbook_deposits_source_idx');
                $table->dropColumn('source_contribution_id');
            });
        }
    }
};
