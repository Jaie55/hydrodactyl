<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Eggs\EggDeletionService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete an egg. Requires a root administrator.')]
#[IsDestructive]
class DeleteEggTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private EggDeletionService $eggs,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $egg = $this->findEgg($request->get('egg'));

        if ($this->dryRun($request)) {
            if (\Pterodactyl\Models\Server::query()->where('egg_id', $egg->id)->exists()) {
                throw new \Pterodactyl\Exceptions\DisplayException(__('exceptions.nest.egg.delete_has_servers'));
            }

            if (\Pterodactyl\Models\Egg::query()->where('config_from', $egg->id)->exists()) {
                throw new \Pterodactyl\Exceptions\DisplayException(__('exceptions.nest.egg.has_children'));
            }

            if (\Pterodactyl\Models\Egg::query()->where('copy_script_from', $egg->id)->exists()) {
                throw new \Pterodactyl\Exceptions\DisplayException(__('exceptions.nest.egg.has_script_children'));
            }

            return $this->dryRunResponse([
                'egg_id' => $egg->id,
                'status' => 'would_delete',
            ]);
        }

        $this->eggs->handle($egg->id);

        return Response::structured([
            'egg_id' => $egg->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'egg' => $schema->union(['string', 'integer'])
                ->description('Egg ID or UUID.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
