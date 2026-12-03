<?php

namespace Pterodactyl\Mcp\Support;

use Laravel\Mcp\Request;

class ScheduleTaskPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function validated(Request $request): array
    {
        $request->merge([
            'continue_on_failure' => $request->get('continue_on_failure', false),
        ]);

        return $request->validate([
            'action' => ['required', 'in:command,power,backup'],
            'payload' => [
                'required_unless:action,backup',
                'nullable',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->get('action') === 'power' && !in_array($value, ['start', 'stop', 'restart', 'kill'], true)) {
                        $fail(__('validation.json_api.power_action_invalid'));
                    }
                },
            ],
            'time_offset' => ['required', 'integer', 'between:0,900'],
            'sequence_id' => ['sometimes', 'integer', 'min:1'],
            'continue_on_failure' => ['sometimes', 'boolean'],
        ]);
    }
}
