<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_disbursements', function (Blueprint $table): void {
            if (! Schema::hasColumn('cash_disbursements', 'treasurer_signature_path')) {
                $table->string('treasurer_signature_path')->nullable()->after('treasurer_certification_notes');
            }
            if (! Schema::hasColumn('cash_disbursements', 'treasurer_signature_hash')) {
                $table->string('treasurer_signature_hash', 64)->nullable()->after('treasurer_signature_path');
            }
            if (! Schema::hasColumn('cash_disbursements', 'treasurer_signature_confirmed_at')) {
                $table->timestamp('treasurer_signature_confirmed_at')->nullable()->after('treasurer_signature_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_disbursements', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                'treasurer_signature_path',
                'treasurer_signature_hash',
                'treasurer_signature_confirmed_at',
            ], fn (string $column): bool => Schema::hasColumn('cash_disbursements', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
