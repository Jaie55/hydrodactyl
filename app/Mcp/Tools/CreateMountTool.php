<?php

namespace Pterodactyl\Mcp\Tools;

use Ramsey\Uuid\Uuid;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Mount;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;

#[Description('Create a mount. Requires a root administrator.')]
class CreateMountTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $data = [
            'name' => $request->get('name'),
            'description' => $request->get('description'),
            'source' => $request->get('source'),
            'target' => $request->get('target'),
            'read_only' => (bool) $request->get('read_only', false),
            'user_mountable' => (bool) $request->get('user_mountable', false),
        ];

        $validated = Validator::make($data, Mount::getRules())->validate();
        $validated['uuid'] = Uuid::uuid4()->toString();

        /** @var Mount $mount */
        $mount = Mount::query()->create($validated);

        return Response::structured([
            'mount' => AdminPresenter::mount($mount),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Mount name.')->required(),
            'description' => $schema->string()->description('Optional description.'),
            'source' => $schema->string()->description('Host path to mount.')->required(),
            'target' => $schema->string()->description('Container path.')->required(),
            'read_only' => $schema->boolean()->description('Mount read-only.')->default(false),
            'user_mountable' => $schema->boolean()->description('Allow users to mount this.')->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
