<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Servers\DetailsModificationService;

#[Description('Update a server owner, name, description or external ID. Requires a root administrator.')]
class UpdateServerDetailsTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private DetailsModificationService $details,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $server = $this->server($request);

        $data = [
            'owner_id' => $request->get('owner_id', $server->owner_id),
            'external_id' => $request->get('external_id', $server->external_id),
            'name' => $request->get('name', $server->name),
            'description' => $request->get('description', $server->description),
        ];

        $rules = collect(Server::getRulesForUpdate($server))
            ->only(['owner_id', 'external_id', 'name', 'description'])
            ->all();
        $rules['description'] = ['nullable', 'string'];

        $validated = Validator::make($data, $rules)->validate();

        /** @var Server $server */
        $server = $this->details->handle($server, $validated);

        return Response::structured([
            'server' => AdminPresenter::server($server),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()->description('The UUID of the server.')->required(),
            'owner_id' => $schema->integer()->description('New owner user ID.'),
            'external_id' => $schema->string()->description('External identifier.'),
            'name' => $schema->string()->description('Server name.'),
            'description' => $schema->string()->description('Server description.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
