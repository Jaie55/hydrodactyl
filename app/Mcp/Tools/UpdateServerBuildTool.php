<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Server;
use Illuminate\Validation\Rule;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Servers\BuildModificationService;

#[Description('Update a server build (resources, limits and allocations). Requires a root administrator.')]
class UpdateServerBuildTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private BuildModificationService $builds,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $server = $this->server($request);

        $missing = new \stdClass();
        $fields = [
            'allocation_id', 'memory', 'overhead_memory', 'swap', 'io', 'cpu', 'threads', 'disk',
            'database_limit', 'allocation_limit', 'backup_limit', 'backup_storage_limit',
            'oom_disabled', 'exclude_from_resource_calculation', 'software_enabled',
        ];
        $data = [];

        foreach ($fields as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = $value;
            }
        }

        foreach (['add_allocations', 'remove_allocations'] as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = array_map('intval', (array) $value);
            }
        }

        $rules = collect(Server::getRules())->only(array_keys($data))->all();
        $rules['description'] = ['nullable', 'string'];

        if (array_key_exists('allocation_id', $data)) {
            $rules['allocation_id'] = [
                'required',
                'integer',
                Rule::exists('allocations', 'id')->where('node_id', $server->node_id),
            ];
        }

        $rules['add_allocations'] = ['sometimes', 'array'];
        $rules['add_allocations.*'] = ['integer', Rule::exists('allocations', 'id')->where('node_id', $server->node_id)->whereNull('server_id')];
        $rules['remove_allocations'] = ['sometimes', 'array'];
        $rules['remove_allocations.*'] = ['integer', Rule::exists('allocations', 'id')->where('node_id', $server->node_id)];

        $validated = Validator::make($data, $rules)->validate();

        /** @var Server $server */
        $server = $this->builds->handle($server, $validated);

        return Response::structured([
            'server' => AdminPresenter::server($server),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()->description('The UUID of the server.')->required(),
            'allocation_id' => $schema->integer()->description('New primary allocation ID.'),
            'add_allocations' => $schema->array()->description('Allocations to add.')->items($schema->integer()),
            'remove_allocations' => $schema->array()->description('Allocations to remove.')->items($schema->integer()),
            'memory' => $schema->integer()->description('Memory limit in MiB.'),
            'overhead_memory' => $schema->integer()->description('Additional memory overhead in MiB.'),
            'swap' => $schema->integer()->description('Swap in MiB, -1 for unlimited.'),
            'io' => $schema->integer()->description('Disk IO weight (10-1000).'),
            'cpu' => $schema->integer()->description('CPU limit in percent.'),
            'threads' => $schema->string()->description('CPU thread pinning, for example 0-1.'),
            'disk' => $schema->integer()->description('Disk limit in MiB.'),
            'database_limit' => $schema->integer()->description('Maximum databases.'),
            'allocation_limit' => $schema->integer()->description('Maximum extra allocations.'),
            'backup_limit' => $schema->integer()->description('Maximum backups.'),
            'backup_storage_limit' => $schema->integer()->description('Backup storage limit in MiB.'),
            'oom_disabled' => $schema->boolean()->description('Disable the OOM killer.'),
            'exclude_from_resource_calculation' => $schema->boolean()->description('Exclude from node resource usage.'),
            'software_enabled' => $schema->boolean()->description('Enable software management.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
