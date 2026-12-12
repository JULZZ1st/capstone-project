<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PACKAGE_MIGRATIONS = [
        '2025_01_01_000000_create_regions_table',
        '2025_01_01_000001_create_provinces_table',
        '2025_01_01_000002_create_cities_table',
        '2025_01_01_000003_create_barangays_table',
    ];

    public function up(): void
    {
        $tables = ['regions', 'provinces', 'cities', 'barangays'];

        // A fresh database must be allowed to run the package migrations normally.
        if (collect($tables)->contains(fn (string $table): bool => ! Schema::hasTable($table))) {
            return;
        }

        $this->alignExistingSchema();

        if (! $this->matchesPackageSchema()) {
            throw new RuntimeException('Existing PSGC tables do not match the package migration definitions; migration history was not changed.');
        }

        $batch = ((int) DB::table('migrations')->max('batch')) + 1;
        foreach (self::PACKAGE_MIGRATIONS as $migration) {
            DB::table('migrations')->insertOrIgnore([
                'migration' => $migration,
                'batch' => $batch,
            ]);
        }
    }

    public function down(): void
    {
        // Migration history reconciliation is intentionally irreversible. The
        // package tables and their records must never be dropped on rollback.
    }

    private function alignExistingSchema(): void
    {
        $indexDefinitions = [
            'regions' => [
                ['name'],
            ],
            'provinces' => [
                ['region_code', 'name'],
                ['region_code'],
            ],
            'cities' => [
                ['region_code'],
                ['province_code'],
                ['is_city'],
                ['city_class'],
                ['region_code', 'province_code', 'name'],
            ],
            'barangays' => [
                ['city_code'],
                ['city_code', 'name'],
            ],
        ];

        foreach ($indexDefinitions as $tableName => $indexes) {
            foreach ($indexes as $columns) {
                if (! Schema::hasIndex($tableName, $columns)) {
                    Schema::table($tableName, fn (Blueprint $table) => $table->index($columns));
                }
            }
        }

        // The package defines these as string columns. Widening the existing
        // code columns preserves every value and prevents future code truncation.
        foreach ([
            ['regions', 'code'],
            ['provinces', 'code'],
            ['provinces', 'region_code'],
            ['cities', 'code'],
            ['cities', 'region_code'],
            ['cities', 'province_code'],
            ['barangays', 'code'],
            ['barangays', 'city_code'],
        ] as [$tableName, $columnName]) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $columnName): void {
                $column = $table->string($columnName);
                if ($tableName === 'cities' && $columnName === 'province_code') {
                    $column->nullable();
                }
                $column->change();
            });
        }

        Schema::table('cities', fn (Blueprint $table) => $table->boolean('is_city')->default(true)->change());
    }

    private function matchesPackageSchema(): bool
    {
        $requiredColumns = [
            'regions' => ['code', 'name', 'short_name', 'created_at', 'updated_at'],
            'provinces' => ['code', 'name', 'region_code', 'created_at', 'updated_at'],
            'cities' => ['code', 'name', 'region_code', 'province_code', 'is_city', 'city_class', 'created_at', 'updated_at'],
            'barangays' => ['code', 'name', 'city_code', 'created_at', 'updated_at'],
        ];

        foreach ($requiredColumns as $tableName => $columns) {
            if (array_diff($columns, Schema::getColumnListing($tableName)) !== []) {
                return false;
            }
        }

        return true;
    }
};
