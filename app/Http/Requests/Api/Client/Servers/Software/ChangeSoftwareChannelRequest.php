<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Software;

use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class ChangeSoftwareChannelRequest extends ClientApiRequest
{
    public function permission(): string
    {
        return 'startup.software';
    }

    public function rules(): array
    {
        return [
            'channel' => ['required', 'string', 'max:64'],
            'should_backup' => ['sometimes', 'boolean'],
        ];
    }
}
