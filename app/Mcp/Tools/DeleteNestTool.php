<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Nests\NestDeletionService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete a nest. Requires a root administrator.')]
#[IsDestructive]
class DeleteNestTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private NestDeletionService $nests,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $nest = $this->findNest($request->get('nest'));

        if ($this->dryRun($request)) {
            if ($nest->eggs()->exists()) {
                throw new \Pterodactyl\Exceptions\DisplayException(__('exceptions.nest.delete_has_eggs'));
            }

            return $this->dryRunResponse([
                'nest_id' => $nest->id,
                'status' => 'would_delete',
            ]);
        }

        $this->nests->handle($nest->id);

        return Response::structured([
            'nest_id' => $nest->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'nest' => $schema->union(['string', 'integer'])
                ->description('Nest ID or UUID.')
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
