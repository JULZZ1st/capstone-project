<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->decimal('total_quantity', 14, 4)->default(0)->after('quantity');
        });

        Schema::table('inventory_movement_returns', function (Blueprint $table): void {
            $table->string('item_condition', 20)->default('good')->after('quantity');
            $table->text('remarks')->nullable()->after('reference_number');
        });

        // Legacy returns always replenished available stock, so classify them as good.
        DB::table('inventory_movement_returns')->whereNull('item_condition')->update(['item_condition' => 'good']);

        // Previously, current_quantity tracked available stock while open returnable
        // releases existed only on their stock-out movements. Restore total stock as
        // available plus the remaining borrowed quantity in base units.
        DB::table('inventory_items')->orderBy('id')->chunkById(200, function ($items): void {
            foreach ($items as $item) {
                $factor = max((float) ($item->base_unit_factor ?? 1), 0.0001);
                $openLoanUnits = DB::table('inventory_stock_movements')
                    ->where('inventory_item_id', $item->id)
                    ->where('movement_type', 'stock_out')
                    ->whereNotNull('expected_return_at')
                    ->get(['quantity', 'returned_quantity'])
                    ->sum(fn ($movement): float => max(0, (float) $movement->quantity - (float) $movement->returned_quantity));

                DB::table('inventory_items')->where('id', $item->id)->update([
                    'total_quantity' => round((float) $item->current_quantity + ($openLoanUnits * $factor), 4),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movement_returns', function (Blueprint $table): void {
            $table->dropColumn(['item_condition', 'remarks']);
        });

        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->dropColumn('total_quantity');
        });
    }
};
