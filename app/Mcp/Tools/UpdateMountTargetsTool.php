<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;

#[Description('Attach or detach eggs and nodes from a mount. Requires a root administrator.')]
class UpdateMountTargetsTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $mount = $this->findMount($request->get('mount'));

        $validated = $request->validate([
            'add_eggs' => ['sometimes', 'array'],
            'add_eggs.*' => ['integer', 'exists:eggs,id'],
            'remove_eggs' => ['sometimes', 'array'],
            'remove_eggs.*' => ['integer', 'exists:eggs,id'],
            'add_nodes' => ['sometimes', 'array'],
            'add_nodes.*' => ['integer', 'exists:nodes,id'],
            'remove_nodes' => ['sometimes', 'array'],
            'remove_nodes.*' => ['integer', 'exists:nodes,id'],
        ]);

        if (!empty($validated['add_eggs'])) {
            $mount->eggs()->syncWithoutDetaching($validated['add_eggs']);
        }

        if (!empty($validated['remove_eggs'])) {
            $mount->eggs()->detach($validated['remove_eggs']);
        }

        if (!empty($validated['add_nodes'])) {
            $mount->nodes()->syncWithoutDetaching($validated['add_nodes']);
        }

        if (!empty($validated['remove_nodes'])) {
            $mount->nodes()->detach($validated['remove_nodes']);
        }

        return Response::structured([
            'mount' => AdminPresenter::mount($mount->refresh(), true),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mount' => $schema->union(['string', 'integer'])->description('Mount ID or UUID.')->required(),
            'add_eggs' => $schema->array()->description('Egg IDs to attach.')->items($schema->integer()),
            'remove_eggs' => $schema->array()->description('Egg IDs to detach.')->items($schema->integer()),
            'add_nodes' => $schema->array()->description('Node IDs to attach.')->items($schema->integer()),
            'remove_nodes' => $schema->array()->description('Node IDs to detach.')->items($schema->integer()),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
