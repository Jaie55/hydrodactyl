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
use Pterodactyl\Services\Nests\NestCreationService;

#[Description('Create a nest. Requires a root administrator.')]
class CreateNestTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private NestCreationService $nests,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $validated = Validator::make([
            'name' => $request->get('name'),
            'description' => $request->get('description'),
        ], [
            'name' => 'required|string|min:1|max:191|regex:/^[\w\- ]+$/',
            'description' => 'string|nullable',
        ])->validate();

        /** @var Nest $nest */
        $nest = $this->nests->handle($validated);

        return Response::structured([
            'nest' => AdminPresenter::nest($nest),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nest name.')->required(),
            'description' => $schema->string()->description('Optional description.')->nullable(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
