<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Pterodactyl\Contracts\Repository\EggVariableRepositoryInterface;

#[Description('Delete a variable from an egg. Requires a root administrator.')]
#[IsDestructive]
class DeleteEggVariableTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private EggVariableRepositoryInterface $variables,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $egg = $this->findEgg($request->get('egg'));
        $variable = $this->findEggVariable($egg, (int) $request->get('variable_id'));

        if ($this->dryRun($request)) {
            return $this->dryRunResponse([
                'egg_id' => $egg->id,
                'variable_id' => $variable->id,
                'status' => 'would_delete',
            ]);
        }

        $this->variables->delete($variable->id);

        return Response::structured([
            'egg_id' => $egg->id,
            'variable_id' => $variable->id,
            'status' => 'deleted',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'egg' => $schema->union(['string', 'integer'])->description('Egg ID or UUID.')->required(),
            'variable_id' => $schema->integer()->description('Variable ID.')->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Preview the deletion without making changes.')
                ->default(false),
        ];
    }
}
