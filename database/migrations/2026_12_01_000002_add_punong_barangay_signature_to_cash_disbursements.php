<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_disbursements', function (Blueprint $table): void {
            if (! Schema::hasColumn('cash_disbursements', 'approver_signature_path')) {
                $table->string('approver_signature_path')->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn('cash_disbursements', 'approver_signature_hash')) {
                $table->string('approver_signature_hash', 64)->nullable()->after('approver_signature_path');
            }
            if (! Schema::hasColumn('cash_disbursements', 'approver_signature_confirmed_at')) {
                $table->timestamp('approver_signature_confirmed_at')->nullable()->after('approver_signature_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_disbursements', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                'approver_signature_path',
                'approver_signature_hash',
                'approver_signature_confirmed_at',
            ], fn (string $column): bool => Schema::hasColumn('cash_disbursements', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
