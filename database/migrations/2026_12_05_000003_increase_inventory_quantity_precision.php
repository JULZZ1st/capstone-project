<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->decimal('current_quantity', 14, 4)->default(0)->change();
            $table->decimal('minimum_reserve_quantity', 14, 4)->default(0)->change();
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->decimal('quantity', 14, 4)->change();
            $table->decimal('quantity_before', 14, 4)->change();
            $table->decimal('quantity_after', 14, 4)->change();
            $table->decimal('returned_quantity', 14, 4)->default(0)->change();
        });

        Schema::table('inventory_movement_returns', function (Blueprint $table): void {
            $table->decimal('quantity', 14, 4)->change();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->decimal('current_quantity', 12, 2)->default(0)->change();
            $table->decimal('minimum_reserve_quantity', 12, 2)->default(0)->change();
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->decimal('quantity', 12, 2)->change();
            $table->decimal('quantity_before', 12, 2)->change();
            $table->decimal('quantity_after', 12, 2)->change();
            $table->decimal('returned_quantity', 12, 2)->default(0)->change();
        });

        Schema::table('inventory_movement_returns', function (Blueprint $table): void {
            $table->decimal('quantity', 12, 2)->change();
        });
    }
};
