<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->boolean('is_mcp')->default(false);
        });

        // Account keys marked as MCP-only can only authenticate against /mcp, so
        // their existing activity entries can be labelled retroactively.
        DB::table('activity_logs')
            ->whereNotNull('api_key_id')
            ->whereIn('api_key_id', DB::table('api_keys')->select('id')->where('mcp_only', true))
            ->update(['is_mcp' => true]);
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('is_mcp');
        });
    }
};
