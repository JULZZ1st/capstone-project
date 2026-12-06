<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cash_disbursements') || Schema::hasColumn('cash_disbursements', 'request_type')) {
            return;
        }

        Schema::table('cash_disbursements', function (Blueprint $table): void {
            $table->string('request_type', 30)->default('emergency')->after('purpose')->index();
            $table->string('emergency_category')->nullable()->default('Other Emergency')->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('cash_disbursements') || ! Schema::hasColumn('cash_disbursements', 'request_type')) {
            return;
        }

        Schema::table('cash_disbursements', function (Blueprint $table): void {
            $table->dropColumn('request_type');
        });
    }
};
