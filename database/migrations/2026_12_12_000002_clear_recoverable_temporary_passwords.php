<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Temporary passwords must never remain recoverable from a permanent
        // user record. New accounts no longer write this legacy column.
        if (Schema::hasColumn('users', 'temporary_password_encrypted')) {
            \DB::table('users')->update(['temporary_password_encrypted' => null]);
        }
    }

    public function down(): void
    {
        // Values intentionally cannot be restored: they were sensitive,
        // recoverable credentials and are cleared by this migration.
    }
};
