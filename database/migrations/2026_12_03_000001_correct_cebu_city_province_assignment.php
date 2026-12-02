<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cities')) {
            return;
        }

        DB::table('cities')
            ->where('code', '730600000')
            ->where('name', 'City of Cebu')
            ->update(['province_code' => null]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('cities')) {
            return;
        }

        DB::table('cities')
            ->where('code', '730600000')
            ->where('name', 'City of Cebu')
            ->whereNull('province_code')
            ->update(['province_code' => '702200000']);
    }
};
