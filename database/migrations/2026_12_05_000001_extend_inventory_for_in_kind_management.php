<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        \Illuminate\Support\Facades\DB::table('inventory_units')->updateOrInsert(
            ['key' => 'half_sack'],
            ['label' => 'Half Sack', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        );
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->string('sku', 40)->nullable()->after('id');
            $table->string('brand_name')->nullable()->after('sku');
            $table->string('classification', 30)->default('non_returnable')->after('storage_location');
            $table->decimal('base_unit_factor', 14, 4)->default(1)->after('unit');
            $table->string('base_unit', 40)->nullable()->after('base_unit_factor');
        });

        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->string('transaction_reference', 40)->nullable()->unique();
            $table->string('batch_number', 100)->nullable();
            $table->dateTime('expected_return_at')->nullable();
            $table->string('responsible_party')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->decimal('returned_quantity', 12, 2)->default(0);
        });

        Schema::create('inventory_movement_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_movement_id')->constrained('inventory_stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->dateTime('returned_at');
            $table->string('reference_number', 100)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamps();
        });

        // Preserve all existing inventory; assign stable identifiers to legacy rows.
        \Illuminate\Support\Facades\DB::table('inventory_items')->whereNull('sku')->orderBy('id')->each(function ($item): void {
            \Illuminate\Support\Facades\DB::table('inventory_items')->where('id', $item->id)->update(['sku' => sprintf('IK-%08d', $item->id)]);
        });
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->unique(['workspace_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movement_returns');
        Schema::table('inventory_stock_movements', function (Blueprint $table): void {
            $table->dropUnique(['transaction_reference']);
            $table->dropColumn(['transaction_reference', 'batch_number', 'expected_return_at', 'responsible_party', 'processed_at', 'returned_quantity']);
        });
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->dropUnique(['workspace_id', 'sku']);
            $table->dropColumn(['sku', 'brand_name', 'classification', 'base_unit_factor', 'base_unit']);
        });
    }
};
