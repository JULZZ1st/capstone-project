<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $workspaceId = DB::table('inventory_units')
            ->whereNotNull('workspace_id')
            ->value('workspace_id');

        if ($workspaceId === null) {
            $workspaceId = DB::table('workspaces')
                ->where('status', 'active')
                ->orderBy('id')
                ->value('id');
        }

        if ($workspaceId === null) {
            return;
        }

        DB::table('inventory_units')
            ->where('key', 'half_sack')
            ->whereNull('workspace_id')
            ->update([
                'workspace_id' => $workspaceId,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Workspace ownership is intentionally retained on rollback.
    }
};
