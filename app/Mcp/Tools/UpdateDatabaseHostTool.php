<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\DatabaseHost;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Databases\Hosts\HostUpdateService;

#[Description('Update a database host. Requires a root administrator and a reachable MySQL host.')]
class UpdateDatabaseHostTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private HostUpdateService $hosts,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $host = $this->findDatabaseHost($request->get('database_host'));

        $data = [
            'name' => $request->get('name', $host->name),
            'host' => $request->get('host', $host->host),
            'port' => $request->get('port', $host->port),
            'username' => $request->get('username', $host->username),
        ];

        if (!is_null($request->get('password'))) {
            $data['password'] = $request->get('password');
        }

        $missing = new \stdClass();
        $nodeId = $request->get('node_id', $missing);
        if ($nodeId !== $missing) {
            $data['node_id'] = $nodeId;
        }

        $rules = collect(DatabaseHost::getRulesForUpdate($host))
            ->only(array_keys($data))
            ->all();

        $validated = Validator::make($data, $rules)->validate();

        try {
            /** @var DatabaseHost $host */
            $host = $this->hosts->handle($host->id, $validated);
        } catch (DisplayException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            if ($exception instanceof \PDOException || $exception->getPrevious() instanceof \PDOException) {
                throw new DisplayException(
                    __('exceptions.databases.connection_error', ['error' => $exception->getMessage()]),
                    $exception,
                );
            }

            Log::error('Failed to update a database host from MCP.', ['database_host_id' => $host->id, 'error' => $exception->getMessage()]);
            throw new DisplayException(__('exceptions.mcp.internal_error'), $exception);
        }

        return Response::structured([
            'database_host' => AdminPresenter::databaseHost($host),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'database_host' => $schema->integer()->description('Database host ID.')->required(),
            'name' => $schema->string()->description('Display name.'),
            'host' => $schema->string()->description('MySQL hostname or IP.'),
            'port' => $schema->integer()->description('MySQL port.'),
            'username' => $schema->string()->description('MySQL username.'),
            'password' => $schema->string()->description('New MySQL password.'),
            'node_id' => $schema->integer()->description('Linked node ID.')->nullable(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
