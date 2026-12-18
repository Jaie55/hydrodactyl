<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Rules\Fqdn;
use Pterodactyl\Models\Node;
use Illuminate\Validation\Rule;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Enums\Daemon\DaemonType;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Nodes\NodeCreationService;

#[Description('Create a node. Requires a root administrator.')]
class CreateNodeTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private NodeCreationService $nodes,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $data = [
            'name' => $request->get('name'),
            'description' => $request->get('description'),
            'location_id' => $request->get('location_id'),
            'fqdn' => $request->get('fqdn'),
            'internal_fqdn' => $request->get('internal_fqdn'),
            'scheme' => $request->get('scheme', 'https'),
            'behind_proxy' => (bool) $request->get('behind_proxy', false),
            'public' => (bool) $request->get('public', true),
            'maintenance_mode' => (bool) $request->get('maintenance_mode', false),
            'memory' => $request->get('memory'),
            'memory_overallocate' => (int) $request->get('memory_overallocate', 0),
            'disk' => $request->get('disk'),
            'disk_overallocate' => (int) $request->get('disk_overallocate', 0),
            'daemonType' => $request->get('daemon_type', DaemonType::WINGS->value),
            'daemonSFTP' => (int) $request->get('daemon_sftp', 2022),
            'daemonListen' => (int) $request->get('daemon_listen', 8080),
            'daemonBase' => $request->get('daemon_base', '/var/lib/pterodactyl/volumes'),
            'upload_size' => (int) $request->get('upload_size', 100),
        ];

        $rules = Node::getRules();
        $rules['fqdn'][] = Fqdn::make('scheme');
        $rules['internal_fqdn'] = ['nullable', 'string', Fqdn::make('scheme')];
        $rules['daemonType'] = ['required', 'string', Rule::in(DaemonType::values())];
        $rules['daemonBase'][] = 'not_regex:/\.\./';
        $rules['location_id'] = ['required', 'numeric', 'exists:locations,id'];

        $validated = Validator::make($data, $rules)->validate();

        /** @var Node $node */
        $node = $this->nodes->handle($validated);

        return Response::structured([
            'node' => AdminPresenter::node($node),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Node name.')->required(),
            'description' => $schema->string()->description('Optional description.')->nullable(),
            'location_id' => $schema->integer()->description('Location ID.')->required(),
            'fqdn' => $schema->string()->description('Public hostname or IP address.')->required(),
            'internal_fqdn' => $schema->string()->description('Internal hostname used by the panel.')->nullable(),
            'scheme' => $schema->string()->description('http or https.')->enum(['http', 'https'])->default('https'),
            'behind_proxy' => $schema->boolean()->description('Whether the node is behind a proxy.')->default(false),
            'public' => $schema->boolean()->description('Whether the node is public.')->default(true),
            'maintenance_mode' => $schema->boolean()->description('Enable maintenance mode.')->default(false),
            'memory' => $schema->integer()->description('Total memory in MiB.')->required(),
            'memory_overallocate' => $schema->integer()->description('Memory overallocation percentage.')->default(0),
            'disk' => $schema->integer()->description('Total disk in MiB.')->required(),
            'disk_overallocate' => $schema->integer()->description('Disk overallocation percentage.')->default(0),
            'daemon_type' => $schema->string()
                ->description('Daemon type.')
                ->enum(DaemonType::values())
                ->default(DaemonType::WINGS->value),
            'daemon_sftp' => $schema->integer()->description('SFTP port.')->default(2022),
            'daemon_listen' => $schema->integer()->description('Daemon port.')->default(8080),
            'daemon_base' => $schema->string()
                ->description('Daemon data directory.')
                ->default('/var/lib/pterodactyl/volumes'),
            'upload_size' => $schema->integer()->description('Maximum upload size in MiB.')->default(100),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
