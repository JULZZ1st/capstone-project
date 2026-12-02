<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donors', function (Blueprint $table): void {
            $table->index(['workspace_id', 'status', 'full_name'], 'donors_workspace_status_name_idx');
        });

        Schema::table('contributions', function (Blueprint $table): void {
            $table->index(['workspace_id', 'type', 'status', 'received_at'], 'contributions_workspace_type_status_received_idx');
        });

        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->index(['workspace_id', 'status', 'updated_at'], 'inventory_workspace_status_updated_idx');
        });

        Schema::table('cash_disbursements', function (Blueprint $table): void {
            $table->index(['workspace_id', 'status', 'approved_at'], 'disbursements_workspace_status_approved_idx');
        });

        Schema::table('bank_ledger_entries', function (Blueprint $table): void {
            $table->index(['workspace_id', 'bank_account', 'status', 'transaction_date'], 'ledger_workspace_account_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bank_ledger_entries', function (Blueprint $table): void {
            $table->dropIndex('ledger_workspace_account_status_date_idx');
        });

        Schema::table('cash_disbursements', function (Blueprint $table): void {
            $table->dropIndex('disbursements_workspace_status_approved_idx');
        });

        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->dropIndex('inventory_workspace_status_updated_idx');
        });

        Schema::table('contributions', function (Blueprint $table): void {
            $table->dropIndex('contributions_workspace_type_status_received_idx');
        });

        Schema::table('donors', function (Blueprint $table): void {
            $table->dropIndex('donors_workspace_status_name_idx');
        });
    }
};
