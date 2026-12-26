<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Software;

use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class GetSoftwareUpdateRequest extends ClientApiRequest
{
    public function permission(): string
    {
        return 'startup.software';
    }

    public function rules(): array
    {
        return [
            'refresh' => ['sometimes', 'boolean'],
        ];
    }
}
