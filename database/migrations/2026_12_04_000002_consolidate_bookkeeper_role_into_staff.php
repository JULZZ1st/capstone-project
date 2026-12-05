<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $staffId = DB::table('roles')->where('name', 'staff')->value('id');

            if ($staffId === null) {
                DB::table('roles')->insert([
                    'name' => 'staff',
                    'display_name' => 'Staff',
                    'description' => 'Performs combined Treasurer and Bookkeeper operational responsibilities.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $staffId = DB::table('roles')->where('name', 'staff')->value('id');
            }

            $legacyRoleIds = DB::table('roles')->where('name', 'bookkeeper')->lockForUpdate()->pluck('id');

            if ($legacyRoleIds->isEmpty()) {
                return;
            }

            DB::table('users')->whereIn('role_id', $legacyRoleIds)->update(['role_id' => $staffId, 'updated_at' => now()]);
            DB::table('workspace_memberships')->whereIn('role_id', $legacyRoleIds)->update(['role_id' => $staffId, 'updated_at' => now()]);

            DB::table('roles')->whereIn('id', $legacyRoleIds)->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))->from('users')->whereColumn('users.role_id', 'roles.id');
            })->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))->from('workspace_memberships')->whereColumn('workspace_memberships.role_id', 'roles.id');
            })->delete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('This role consolidation cannot be reversed without losing the original operational role assignment mapping.');
    }
};
