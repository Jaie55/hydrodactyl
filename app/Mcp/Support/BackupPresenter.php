<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Backup;

class BackupPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Backup $backup): array
    {
        return [
            'uuid' => $backup->uuid,
            'name' => $backup->name,
            'is_successful' => $backup->is_successful,
            'is_locked' => $backup->is_locked,
            'is_automatic' => $backup->is_automatic,
            'bytes' => $backup->bytes,
            'disk' => $backup->disk->value,
            'checksum' => $backup->checksum,
            'snapshot_id' => $backup->snapshot_id,
            'created_at' => $backup->created_at->toAtomString(),
            'completed_at' => $backup->completed_at?->toAtomString(),
        ];
    }
}
