<?php

namespace Pterodactyl\Mcp\Support;

use Carbon\Carbon;
use Laravel\Mcp\Request;
use Pterodactyl\Helpers\Utilities;
use Pterodactyl\Exceptions\DisplayException;

class SchedulePayload
{
    /**
     * @return array<string, mixed>
     */
    public static function validated(Request $request): array
    {
        $request->merge([
            'minute' => $request->get('minute', '*'),
            'hour' => $request->get('hour', '*'),
            'day_of_month' => $request->get('day_of_month', '*'),
            'month' => $request->get('month', '*'),
            'day_of_week' => $request->get('day_of_week', '*'),
            'is_active' => $request->get('is_active', true),
            'only_when_online' => $request->get('only_when_online', false),
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'minute' => ['required', 'string'],
            'hour' => ['required', 'string'],
            'day_of_month' => ['required', 'string'],
            'month' => ['required', 'string'],
            'day_of_week' => ['required', 'string'],
            'is_active' => ['required', 'boolean'],
            'only_when_online' => ['required', 'boolean'],
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function nextRunAt(array $data): Carbon
    {
        try {
            return Utilities::getScheduleNextRunDate(
                $data['minute'],
                $data['hour'],
                $data['day_of_month'],
                $data['month'],
                $data['day_of_week']
            );
        } catch (\Exception $exception) {
            throw new DisplayException(__('exceptions.client.schedules.cron_invalid'), $exception);
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function attributes(array $data, Carbon $nextRunAt): array
    {
        return [
            'name' => $data['name'],
            'cron_day_of_week' => $data['day_of_week'],
            'cron_month' => $data['month'],
            'cron_day_of_month' => $data['day_of_month'],
            'cron_hour' => $data['hour'],
            'cron_minute' => $data['minute'],
            'is_active' => (bool) $data['is_active'],
            'only_when_online' => (bool) $data['only_when_online'],
            'next_run_at' => $nextRunAt,
        ];
    }
}
