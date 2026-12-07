<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'temporary_password_encrypted')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->text('temporary_password_encrypted')->nullable()->after('must_change_password');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'temporary_password_encrypted')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('temporary_password_encrypted');
            });
        }
    }
};
