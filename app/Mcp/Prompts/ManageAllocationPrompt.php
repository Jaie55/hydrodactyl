<?php

namespace Pterodactyl\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Mcp\Support\RequiresReadScope;
use Laravel\Mcp\Server\Contracts\Completable;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\CompletesServerArguments;

#[Description('Review a server allocation and its network configuration.')]
class ManageAllocationPrompt extends Prompt implements Completable
{
    use CompletesServerArguments;
    use RequiresReadScope;

    protected string $name = 'manage-allocation';

    protected string $title = 'Manage Allocation';

    public function __construct(private ServerAccess $access)
    {
    }

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw ValidationException::withMessages(['auth' => __('exceptions.mcp.account_required')]);
        }

        $this->ensureReadScope($user);

        $validated = $request->validate([
            'server' => ['required', 'string'],
            'allocation' => ['required', 'integer'],
        ]);

        try {
            $server = $this->access->resolve($user, $validated['server']);
            $this->access->authorize($user, $server, Permission::ACTION_ALLOCATION_READ);
            $allocation = $this->access->allocation($server, (int) $validated['allocation']);
        } catch (DisplayException $exception) {
            throw ValidationException::withMessages(['allocation' => $exception->getMessage()]);
        }

        return Response::text(implode("\n", [
            sprintf('Review allocation %s on the server "%s" (UUID: %s).', $allocation->toString(), $server->name, $server->uuid),
            sprintf('Primary allocation: %s.', $allocation->id === $server->allocation_id ? 'yes' : 'no'),
            '',
            'Use list-allocations to compare every allocation and its notes.',
            'Check whether the allocation is the primary one and whether the server is using an allocation limit.',
            '',
            'Do not delete the allocation, change the primary allocation or update its notes without explicit confirmation.',
            'When confirmed, use set-primary-allocation, update-allocation or delete-allocation with an idempotency_key. Use dry_run=true on delete-allocation first.',
        ]));
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument('server', 'UUID of the server that owns the allocation.', true),
            new Argument('allocation', 'ID of the allocation to review.', true),
        ];
    }
}
