<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Nodes\NodeUpdateService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Exceptions\Service\Node\ConfigurationNotPersistedException;

#[Description('Regenerate the daemon token for a node. Requires a root administrator.')]
#[IsDestructive]
class ResetNodeTokenTool extends AdminTool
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

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'node_id' => $node->id,
                'status' => 'would_reset',
            ]);
        }

        try {
            $node = $this->nodes->handle($node, [], true);
        } catch (ConfigurationNotPersistedException $exception) {
            $node->refresh();

            return Response::structured([
                'node' => AdminPresenter::node($node),
                'status' => 'reset_pending_daemon_sync',
                'daemon_synced' => false,
                'message' => $exception->getMessage(),
            ]);
        }

        return Response::structured([
            'node' => AdminPresenter::node($node),
            'status' => 'reset',
            'daemon_synced' => true,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'node' => $schema->union(['string', 'integer'])->description('Node ID or UUID.')->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the token reset without changing the node.')
                ->default(false),
        ];
    }
}
