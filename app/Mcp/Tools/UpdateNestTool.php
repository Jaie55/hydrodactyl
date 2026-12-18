<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Nest;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Nests\NestUpdateService;

#[Description('Update a nest. Requires a root administrator.')]
class UpdateNestTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private NestUpdateService $nests,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $nest = $this->findNest($request->get('nest'));

        $missing = new \stdClass();
        $data = [];

        foreach (['name', 'description'] as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = $value;
            }
        }

        $rules = [
            'name' => 'required|string|min:1|max:191|regex:/^[\w\- ]+$/',
            'description' => 'string|nullable',
        ];

        $validated = Validator::make($data, array_intersect_key($rules, $data))->validate();

        /* @var Nest $nest */
        $this->nests->handle($nest->id, $validated);
        $nest->refresh();

        return Response::structured([
            'nest' => AdminPresenter::nest($nest),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'nest' => $schema->union(['string', 'integer'])->description('Nest ID or UUID.')->required(),
            'name' => $schema->string()->description('Nest name.'),
            'description' => $schema->string()->description('Optional description.')->nullable(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
