<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('contribution_items', 'product_description')) {
                $table->text('product_description')->nullable();
            }
            if (! Schema::hasColumn('contribution_items', 'base_unit')) {
                $table->string('base_unit', 40)->nullable();
            }
            if (! Schema::hasColumn('contribution_items', 'conversion_factor')) {
                $table->decimal('conversion_factor', 14, 4)->default(1);
            }
            if (! Schema::hasColumn('contribution_items', 'equivalent_quantity')) {
                $table->decimal('equivalent_quantity', 14, 4)->nullable();
            }
            if (! Schema::hasColumn('contribution_items', 'estimated_unit_value')) {
                $table->decimal('estimated_unit_value', 12, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('contribution_items', function (Blueprint $table): void {
            $columns = array_values(array_filter(
                ['product_description', 'base_unit', 'conversion_factor', 'equivalent_quantity', 'estimated_unit_value'],
                fn (string $column): bool => Schema::hasColumn('contribution_items', $column),
            ));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
