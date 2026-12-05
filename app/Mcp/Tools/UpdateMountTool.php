<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Mount;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;

#[Description('Update a mount. Requires a root administrator.')]
class UpdateMountTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $mount = $this->findMount($request->get('mount'));

        $missing = new \stdClass();
        $data = [];

        foreach (['name', 'description', 'source', 'target', 'read_only', 'user_mountable'] as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = $value;
            }
        }

        $rules = collect(Mount::getRulesForUpdate($mount))->only(array_keys($data))->all();
        $validated = Validator::make($data, $rules)->validate();

        /* @var Mount $mount */
        $mount->forceFill($validated)->save();

        return Response::structured([
            'mount' => AdminPresenter::mount($mount->refresh()),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mount' => $schema->union(['string', 'integer'])->description('Mount ID or UUID.')->required(),
            'name' => $schema->string()->description('Mount name.'),
            'description' => $schema->string()->description('Optional description.'),
            'source' => $schema->string()->description('Host path to mount.'),
            'target' => $schema->string()->description('Container path.'),
            'read_only' => $schema->boolean()->description('Mount read-only.'),
            'user_mountable' => $schema->boolean()->description('Allow users to mount this.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
