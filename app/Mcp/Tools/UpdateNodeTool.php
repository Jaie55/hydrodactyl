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
use Pterodactyl\Services\Nodes\NodeUpdateService;

#[Description('Update a node. Requires a root administrator.')]
class UpdateNodeTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private NodeUpdateService $nodes,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $node = $this->findNode($request->get('node'));

        $missing = new \stdClass();
        $fields = [
            'name', 'description', 'location_id', 'fqdn', 'internal_fqdn', 'scheme',
            'behind_proxy', 'public', 'maintenance_mode', 'memory', 'memory_overallocate',
            'disk', 'disk_overallocate', 'upload_size',
        ];
        $data = [];

        foreach ($fields as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = $value;
            }
        }

        $mapping = [
            'daemon_type' => 'daemonType',
            'daemon_sftp' => 'daemonSFTP',
            'daemon_listen' => 'daemonListen',
            'daemon_base' => 'daemonBase',
        ];

        foreach ($mapping as $input => $column) {
            $value = $request->get($input, $missing);
            if ($value !== $missing) {
                $data[$column] = $value;
            }
        }

        $rules = collect(Node::getRules())->only(array_keys($data))->all();
        $validationData = $data;
        $effectiveScheme = $data['scheme'] ?? $node->scheme;

        if (array_key_exists('fqdn', $data) || array_key_exists('scheme', $data)) {
            $validationData['fqdn'] = $data['fqdn'] ?? $node->fqdn;
            $validationData['scheme'] = $effectiveScheme;
            $rules['fqdn'] = array_merge(Node::getRules()['fqdn'], [Fqdn::make('scheme')]);
        }

        if (array_key_exists('internal_fqdn', $data) || array_key_exists('scheme', $data)) {
            $internalFqdn = array_key_exists('internal_fqdn', $data)
                ? $data['internal_fqdn']
                : $node->internal_fqdn;

            if (array_key_exists('internal_fqdn', $data) || !empty($internalFqdn)) {
                $validationData['internal_fqdn'] = $internalFqdn;
                $validationData['scheme'] = $effectiveScheme;
                $rules['internal_fqdn'] = ['nullable', 'string', Fqdn::make('scheme')];
            }
        }

        if (array_key_exists('daemonType', $data)) {
            $rules['daemonType'] = ['required', 'string', Rule::in(DaemonType::values())];
        }

        if (array_key_exists('daemonBase', $data)) {
            $rules['daemonBase'][] = 'not_regex:/\.\./';
        }

        $validatedAll = Validator::make($validationData, $rules)->validate();
        $validated = array_intersect_key($validatedAll, $data);

        /** @var Node $node */
        $node = $this->nodes->handle($node, $validated, false);

        return Response::structured([
            'node' => AdminPresenter::node($node),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])->description('Node ID or UUID.')->required(),
            'name' => $schema->string()->description('Node name.'),
            'description' => $schema->string()->description('Optional description.')->nullable(),
            'location_id' => $schema->integer()->description('Location ID.'),
            'fqdn' => $schema->string()->description('Public hostname or IP address.'),
            'internal_fqdn' => $schema->string()->description('Internal hostname used by the panel.')->nullable(),
            'scheme' => $schema->string()->description('http or https.')->enum(['http', 'https']),
            'behind_proxy' => $schema->boolean()->description('Whether the node is behind a proxy.'),
            'public' => $schema->boolean()->description('Whether the node is public.'),
            'maintenance_mode' => $schema->boolean()->description('Enable maintenance mode.'),
            'memory' => $schema->integer()->description('Total memory in MiB.'),
            'memory_overallocate' => $schema->integer()->description('Memory overallocation percentage.'),
            'disk' => $schema->integer()->description('Total disk in MiB.'),
            'disk_overallocate' => $schema->integer()->description('Disk overallocation percentage.'),
            'daemon_type' => $schema->string()->description('Daemon type.')->enum(DaemonType::values()),
            'daemon_sftp' => $schema->integer()->description('SFTP port.'),
            'daemon_listen' => $schema->integer()->description('Daemon port.'),
            'daemon_base' => $schema->string()->description('Daemon data directory.'),
            'upload_size' => $schema->integer()->description('Maximum upload size in MiB.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
