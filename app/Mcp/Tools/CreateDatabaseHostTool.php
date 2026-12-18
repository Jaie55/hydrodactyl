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
use Pterodactyl\Services\Databases\Hosts\HostCreationService;

#[Description('Create a database host. Requires a root administrator and a reachable MySQL host.')]
class CreateDatabaseHostTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private HostCreationService $hosts,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $data = [
            'name' => $request->get('name'),
            'host' => $request->get('host'),
            'port' => $request->get('port', 3306),
            'username' => $request->get('username'),
            'password' => $request->get('password'),
            'node_id' => $request->get('node_id'),
        ];

        $validated = Validator::make($data, DatabaseHost::getRules())->validate();

        try {
            /** @var DatabaseHost $host */
            $host = $this->hosts->handle($validated);
        } catch (DisplayException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            if ($exception instanceof \PDOException || $exception->getPrevious() instanceof \PDOException) {
                throw new DisplayException(
                    __('exceptions.databases.connection_error', ['error' => $exception->getMessage()]),
                    $exception,
                );
            }

            Log::error('Failed to create a database host from MCP.', ['error' => $exception->getMessage()]);
            throw new DisplayException(__('exceptions.mcp.internal_error'), $exception);
        }

        return Response::structured([
            'database_host' => AdminPresenter::databaseHost($host),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Display name.')->required(),
            'host' => $schema->string()->description('MySQL hostname or IP.')->required(),
            'port' => $schema->integer()->description('MySQL port.')->default(3306),
            'username' => $schema->string()->description('MySQL username.')->required(),
            'password' => $schema->string()->description('MySQL password.')->required(),
            'node_id' => $schema->integer()->description('Optional node to link this host to.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
