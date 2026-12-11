<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Illuminate\Validation\ValidationException;

trait RequiresReadScope
{
    public function shouldRegister(): bool
    {
        $user = request()->user();

        if (!$user instanceof User) {
            return true;
        }

        return McpScopes::allows($user, 'read');
    }

    protected function ensureReadScope(User $user): void
    {
        if (!McpScopes::allows($user, 'read')) {
            throw ValidationException::withMessages([
                'scope' => __('exceptions.mcp.scope_denied', ['scope' => 'read']),
            ]);
        }
    }
}
