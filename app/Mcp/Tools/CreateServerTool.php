<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Illuminate\Validation\Rule;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Servers\ServerCreationService;

#[Description('Create a server on the panel. Requires a root administrator and a reachable daemon.')]
class CreateServerTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private ServerCreationService $servers,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $egg = Egg::query()->find($request->get('egg_id'));
        if (is_null($egg)) {
            throw new DisplayException(__('exceptions.mcp.egg_not_found'));
        }

        $nestId = (int) $request->get('nest_id', $egg->nest_id);
        if ($nestId !== $egg->nest_id) {
            throw new DisplayException(__('exceptions.mcp.egg_nest_mismatch'));
        }

        $images = $egg->docker_images ?? [];
        $image = (string) ($request->get('image') ?? (reset($images) ?: ''));

        $data = [
            'external_id' => $request->get('external_id'),
            'name' => $request->get('name'),
            'description' => $request->get('description'),
            'owner_id' => $request->get('owner_id'),
            'node_id' => $request->get('node_id'),
            'allocation_id' => $request->get('allocation_id'),
            'nest_id' => $nestId,
            'egg_id' => $egg->id,
            'memory' => $request->get('memory'),
            'swap' => $request->get('swap', 0),
            'disk' => $request->get('disk'),
            'cpu' => $request->get('cpu', 0),
            'io' => $request->get('io', 500),
            'threads' => $request->get('threads'),
            'oom_disabled' => (bool) $request->get('oom_disabled', true),
            'skip_scripts' => (bool) $request->get('skip_scripts', false),
            'startup' => $request->get('startup', $egg->startup),
            'image' => $image,
            'database_limit' => $request->get('database_limit', 0),
            'allocation_limit' => $request->get('allocation_limit', 0),
            'backup_limit' => $request->get('backup_limit', 0),
            'backup_storage_limit' => $request->get('backup_storage_limit', 0),
            'environment' => (array) $request->get('environment', []),
            'allocation_additional' => array_values((array) $request->get('allocation_additional', [])),
            'start_on_completion' => (bool) $request->get('start_on_completion', false),
        ];

        $rules = collect(Server::getRules())
            ->only([
                'external_id', 'owner_id', 'name', 'node_id', 'description', 'memory', 'swap',
                'io', 'cpu', 'threads', 'oom_disabled', 'disk', 'allocation_id', 'nest_id',
                'egg_id', 'startup', 'skip_scripts', 'image', 'database_limit',
                'allocation_limit', 'backup_limit', 'backup_storage_limit',
            ])
            ->all();

        $rules['description'] = ['nullable', 'string'];
        $rules['allocation_id'] = [
            'required',
            'bail',
            'unique:servers',
            Rule::exists('allocations', 'id')->where('node_id', (int) $data['node_id'])->whereNull('server_id'),
        ];
        $rules['allocation_additional.*'] = [
            'integer',
            Rule::exists('allocations', 'id')->where('node_id', (int) $data['node_id'])->whereNull('server_id'),
        ];

        $validated = Validator::make($data, $rules)->validate();
        $validated['environment'] = $data['environment'];
        $validated['allocation_additional'] = array_map('intval', $data['allocation_additional']);
        $validated['start_on_completion'] = $data['start_on_completion'];

        /** @var Server $server */
        $server = $this->servers->handle($validated);

        return Response::structured([
            'server' => AdminPresenter::server($server),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Server name.')->required(),
            'description' => $schema->string()->description('Optional description.'),
            'external_id' => $schema->string()->description('Optional external identifier.'),
            'owner_id' => $schema->integer()->description('User ID of the owner.')->required(),
            'node_id' => $schema->integer()->description('Node ID.')->required(),
            'allocation_id' => $schema->integer()->description('Primary allocation ID.')->required(),
            'nest_id' => $schema->integer()->description('Nest ID. Defaults to the egg nest.'),
            'egg_id' => $schema->integer()->description('Egg ID.')->required(),
            'memory' => $schema->integer()->description('Memory limit in MiB.')->required(),
            'swap' => $schema->integer()->description('Swap in MiB, -1 for unlimited.')->default(0),
            'disk' => $schema->integer()->description('Disk limit in MiB.')->required(),
            'cpu' => $schema->integer()->description('CPU limit in percent.')->default(0),
            'io' => $schema->integer()->description('Disk IO weight.')->default(500),
            'threads' => $schema->string()->description('CPU thread pinning, for example 0-1.'),
            'oom_disabled' => $schema->boolean()->description('Disable the OOM killer.')->default(true),
            'skip_scripts' => $schema->boolean()->description('Skip the egg install script.')->default(false),
            'startup' => $schema->string()->description('Startup command. Defaults to the egg startup.'),
            'image' => $schema->string()->description('Docker image. Defaults to the first egg image.'),
            'database_limit' => $schema->integer()->description('Maximum databases.')->default(0),
            'allocation_limit' => $schema->integer()->description('Maximum extra allocations.')->default(0),
            'backup_limit' => $schema->integer()->description('Maximum backups.')->default(0),
            'backup_storage_limit' => $schema->integer()->description('Backup storage limit in MiB.')->default(0),
            'environment' => $schema->object()
                ->description('Egg variable values keyed by environment variable name.'),
            'allocation_additional' => $schema->array()
                ->description('Extra allocation IDs on the same node.')
                ->items($schema->integer())
                ->default([]),
            'start_on_completion' => $schema->boolean()
                ->description('Start the server once installation finishes.')
                ->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
