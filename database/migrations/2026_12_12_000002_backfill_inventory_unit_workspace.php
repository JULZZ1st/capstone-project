<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $legacyWorkspaceId = DB::table('workspaces')
            ->where('slug', 'legacy')
            ->value('id');

        if ($legacyWorkspaceId === null) {
            return;
        }

        DB::table('inventory_units')
            ->where('key', 'half_sack')
            ->whereNull('workspace_id')
            ->update([
                'workspace_id' => $legacyWorkspaceId,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Workspace ownership is intentionally retained on rollback.
    }
};
