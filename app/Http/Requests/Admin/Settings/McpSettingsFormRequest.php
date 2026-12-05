<?php

namespace Pterodactyl\Http\Requests\Admin\Settings;

use Pterodactyl\Http\Requests\Admin\AdminFormRequest;

class McpSettingsFormRequest extends AdminFormRequest
{
    public function rules(): array
    {
        return [
            'pterodactyl:mcp:enabled' => 'required|in:true,false',
        ];
    }

    public function attributes(): array
    {
        return [
            'pterodactyl:mcp:enabled' => __('validation.attributes.pterodactyl:mcp:enabled'),
        ];
    }
}
