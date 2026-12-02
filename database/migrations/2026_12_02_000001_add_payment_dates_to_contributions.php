<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contributions')) {
            return;
        }

        Schema::table('contributions', function (Blueprint $table): void {
            if (! Schema::hasColumn('contributions', 'check_date')) {
                $table->date('check_date')->nullable();
            }
            if (! Schema::hasColumn('contributions', 'bank_deposit_date')) {
                $table->date('bank_deposit_date')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('contributions')) {
            return;
        }

        Schema::table('contributions', function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['check_date', 'bank_deposit_date'],
                fn (string $column): bool => Schema::hasColumn('contributions', $column),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
