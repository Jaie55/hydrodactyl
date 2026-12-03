<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Task;
use Pterodactyl\Models\Schedule;

class SchedulePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Schedule $schedule): array
    {
        $schedule->loadMissing('tasks');

        return [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'cron' => [
                'minute' => $schedule->cron_minute,
                'hour' => $schedule->cron_hour,
                'day_of_month' => $schedule->cron_day_of_month,
                'month' => $schedule->cron_month,
                'day_of_week' => $schedule->cron_day_of_week,
            ],
            'is_active' => $schedule->is_active,
            'only_when_online' => $schedule->only_when_online,
            'is_processing' => $schedule->is_processing,
            'last_run_at' => $schedule->last_run_at?->toAtomString(),
            'next_run_at' => $schedule->next_run_at?->toAtomString(),
            'tasks' => $schedule->tasks->map(fn (Task $task) => [
                'id' => $task->id,
                'sequence_id' => $task->sequence_id,
                'action' => $task->action,
                'payload' => $task->payload,
                'time_offset' => $task->time_offset,
                'continue_on_failure' => $task->continue_on_failure,
                'is_queued' => $task->is_queued,
                'is_processing' => $task->is_processing,
            ])->values()->all(),
        ];
    }
}
