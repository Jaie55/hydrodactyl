<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Nest;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Mount;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Exceptions\DisplayException;

abstract class AdminTool extends ServerTool
{
    protected function admin(Request $request): User
    {
        $user = $this->user($request);

        if (!$user->root_admin) {
            throw new DisplayException(__('exceptions.mcp.admin_required'));
        }

        return $user;
    }

    protected function findUser(int|string $id): User
    {
        /** @var User|null $user */
        $user = is_numeric($id)
            ? User::query()->find($id)
            : User::query()->where('uuid', $id)->orWhere('email', $id)->first();

        if (is_null($user)) {
            throw new DisplayException(__('exceptions.mcp.user_not_found'));
        }

        return $user;
    }

    protected function findNode(int|string $id): Node
    {
        /** @var Node|null $node */
        $node = is_numeric($id)
            ? Node::query()->find($id)
            : Node::query()->where('uuid', $id)->first();

        if (is_null($node)) {
            throw new DisplayException(__('exceptions.mcp.node_not_found'));
        }

        return $node;
    }

    protected function findNest(int|string $id): Nest
    {
        /** @var Nest|null $nest */
        $nest = is_numeric($id)
            ? Nest::query()->find($id)
            : Nest::query()->where('uuid', $id)->first();

        if (is_null($nest)) {
            throw new DisplayException(__('exceptions.mcp.nest_not_found'));
        }

        return $nest;
    }

    protected function findEgg(int|string $id): Egg
    {
        /** @var Egg|null $egg */
        $egg = is_numeric($id)
            ? Egg::query()->find($id)
            : Egg::query()->where('uuid', $id)->first();

        if (is_null($egg)) {
            throw new DisplayException(__('exceptions.mcp.egg_not_found'));
        }

        return $egg;
    }

    protected function findLocation(int|string $id): Location
    {
        /** @var Location|null $location */
        $location = is_numeric($id)
            ? Location::query()->find($id)
            : Location::query()->where('short', $id)->first();

        if (is_null($location)) {
            throw new DisplayException(__('exceptions.mcp.location_not_found'));
        }

        return $location;
    }

    protected function findAllocation(Node $node, int $id): Allocation
    {
        /** @var Allocation|null $allocation */
        $allocation = $node->allocations()->whereKey($id)->first();

        if (is_null($allocation)) {
            throw new DisplayException(__('exceptions.mcp.node_allocation_not_found'));
        }

        return $allocation;
    }

    protected function findDatabaseHost(int|string $id): DatabaseHost
    {
        /** @var DatabaseHost|null $host */
        $host = DatabaseHost::query()->find($id);

        if (is_null($host)) {
            throw new DisplayException(__('exceptions.mcp.database_host_not_found'));
        }

        return $host;
    }

    protected function findMount(int|string $id): Mount
    {
        /** @var Mount|null $mount */
        $mount = is_numeric($id)
            ? Mount::query()->find($id)
            : Mount::query()->where('uuid', $id)->first();

        if (is_null($mount)) {
            throw new DisplayException(__('exceptions.mcp.mount_not_found'));
        }

        return $mount;
    }

    protected function findEggVariable(Egg $egg, int $id): EggVariable
    {
        /** @var EggVariable|null $variable */
        $variable = $egg->variables()->whereKey($id)->first();

        if (is_null($variable)) {
            throw new DisplayException(__('exceptions.mcp.egg_variable_not_found'));
        }

        return $variable;
    }
}
