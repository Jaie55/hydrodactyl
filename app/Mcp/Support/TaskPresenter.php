<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Task;

class TaskPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Task $task): array
    {
        return [
            'id' => $task->id,
            'sequence_id' => $task->sequence_id,
            'action' => $task->action,
            'payload' => $task->payload,
            'time_offset' => $task->time_offset,
            'continue_on_failure' => $task->continue_on_failure,
            'is_queued' => $task->is_queued,
            'is_processing' => $task->is_processing,
        ];
    }
}
