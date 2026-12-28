<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Services\Locations\LocationDeletionService;

#[Description('Delete a location without nodes. Requires a root administrator.')]
#[IsDestructive]
class DeleteLocationTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private LocationDeletionService $locations,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $location = $this->findLocation($request->get('location'));

        if ($this->dryRun($request)) {
            if (\Pterodactyl\Models\Node::query()->where('location_id', $location->id)->exists()) {
                throw new \Pterodactyl\Exceptions\DisplayException(__('exceptions.locations.has_nodes'));
            }

            return $this->dryRunResponse([
                'location_id' => $location->id,
                'status' => 'would_delete',
            ]);
        }

        $this->locations->handle($location);

        return Response::structured([
            'location_id' => $location->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'location' => $schema->union(['string', 'integer'])->description('Location ID or short code.')->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
