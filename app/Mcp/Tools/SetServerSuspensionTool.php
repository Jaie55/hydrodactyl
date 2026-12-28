<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Servers\SuspensionService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Suspend or unsuspend a server. Requires a root administrator.')]
#[IsDestructive]
class SetServerSuspensionTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private SuspensionService $suspensions,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $server = $this->server($request);

        $validated = $request->validate([
            'action' => ['required', 'in:suspend,unsuspend'],
        ]);

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'server_uuid' => $server->uuid,
                'action' => $validated['action'],
                'status' => 'would_update',
            ]);
        }

        $this->suspensions->toggle($server, $validated['action']);

        return Response::structured([
            'server' => AdminPresenter::server($server->fresh()),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()->description('The UUID of the server.')->required(),
            'action' => $schema->string()
                ->description('Whether to suspend or unsuspend the server.')
                ->enum(['suspend', 'unsuspend'])
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the change without suspending or unsuspending the server.')
                ->default(false),
        ];
    }
}
