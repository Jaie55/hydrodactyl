<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    public function up(): void
    {
        DB::table('api_keys')
            ->whereNull('mcp_scopes')
            ->update(['mcp_scopes' => json_encode([])]);
    }

    public function down(): void
    {
        // Legacy keys cannot be distinguished from keys created with no scopes.
    }
};
