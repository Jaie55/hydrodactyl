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

#[Description('Suspend or unsuspend a server. Requires a root administrator.')]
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
        ];
    }
}
