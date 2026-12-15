<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Servers\EggAssignmentService;

#[Description('Change the egg and nest used by a server.')]
#[IsDestructive]
class SetEggTool extends ServerTool
{
    public function __construct(ServerAccess $access, private EggAssignmentService $eggs)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_STARTUP_SOFTWARE, true);
        $validated = $request->validate([
            'egg_id' => ['required', 'integer'],
            'nest_id' => ['required', 'integer'],
        ]);

        $originalEggId = $server->egg_id;
        $originalNestId = $server->nest_id;
        $eggId = (int) $validated['egg_id'];
        $nestId = (int) $validated['nest_id'];

        if ((int) $originalEggId === $eggId && (int) $originalNestId === $nestId) {
            return Response::structured([
                'uuid' => $server->uuid,
                'egg_id' => $originalEggId,
                'nest_id' => $originalNestId,
                'status' => 'unchanged',
            ]);
        }

        $this->eggs->handle($server, $eggId, $nestId);

        Activity::event('server:settings.egg')
            ->subject($server)
            ->property([
                'original_egg_id' => $originalEggId,
                'new_egg_id' => $eggId,
                'original_nest_id' => $originalNestId,
                'new_nest_id' => $nestId,
            ])
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'egg_id' => $eggId,
            'nest_id' => $nestId,
            'status' => 'changed',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'egg_id' => $schema->integer()
                ->description('The new egg ID.')
                ->required(),
            'nest_id' => $schema->integer()
                ->description('The nest ID the egg belongs to.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
