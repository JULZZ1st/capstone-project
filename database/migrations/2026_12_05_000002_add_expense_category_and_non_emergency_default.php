<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cash_disbursements')) {
            Schema::table('cash_disbursements', function (Blueprint $table): void {
                if (! Schema::hasColumn('cash_disbursements', 'expense_category')) {
                    $table->string('expense_category', 60)->nullable()->after('purpose')->index();
                }
            });

            if (Schema::hasColumn('cash_disbursements', 'request_type')) {
                Schema::table('cash_disbursements', function (Blueprint $table): void {
                    $table->string('request_type', 30)->default('non_emergency')->change();
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('cash_disbursements')) {
            return;
        }

        if (Schema::hasColumn('cash_disbursements', 'request_type')) {
            Schema::table('cash_disbursements', function (Blueprint $table): void {
                $table->string('request_type', 30)->default('emergency')->change();
            });
        }

        if (Schema::hasColumn('cash_disbursements', 'expense_category')) {
            Schema::table('cash_disbursements', function (Blueprint $table): void {
                $table->dropColumn('expense_category');
            });
        }
    }
};
