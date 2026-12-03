<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\Subuser;

class SubuserPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Subuser $subuser): array
    {
        return [
            'id' => $subuser->id,
            'user_id' => $subuser->user_id,
            'email' => $subuser->user->email,
            'username' => $subuser->user->username,
            'name' => trim($subuser->user->name_first . ' ' . $subuser->user->name_last),
            'permissions' => $subuser->permissions,
            'created_at' => $subuser->created_at->toAtomString(),
        ];
    }
}
