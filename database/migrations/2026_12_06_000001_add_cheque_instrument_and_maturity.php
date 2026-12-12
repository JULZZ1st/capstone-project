<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['contributions', 'cash_disbursement_payments'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'instrument_type')) {
                    $table->string('instrument_type', 30)->nullable()->after($tableName === 'contributions' ? 'payment_method' : 'payment_method');
                }
                if (! Schema::hasColumn($tableName, 'maturity_date')) {
                    $table->date('maturity_date')->nullable()->after('instrument_type');
                }
                $table->index(['instrument_type', 'maturity_date'], $tableName.'_instrument_maturity_index');
            });
        }
    }

    public function down(): void
    {
        foreach (['contributions', 'cash_disbursement_payments'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropIndex($tableName.'_instrument_maturity_index');
                foreach (['maturity_date', 'instrument_type'] as $column) {
                    if (Schema::hasColumn($tableName, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
