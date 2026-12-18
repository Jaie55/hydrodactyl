<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\Egg;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\EggPayload;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Eggs\EggCreationService;

#[Description('Create an egg inside a nest. Requires a root administrator.')]
class CreateEggTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private EggCreationService $eggs,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $data = [
            'nest_id' => $request->get('nest_id'),
            'name' => $request->get('name'),
            'description' => $request->get('description'),
            'startup' => $request->get('startup'),
            'docker_images' => EggPayload::validatedDockerImages((array) $request->get('docker_images', [])),
            'config_from' => $request->get('config_from'),
            'config_stop' => EggPayload::json($request->get('config_stop')),
            'config_startup' => EggPayload::json($request->get('config_startup')),
            'config_logs' => EggPayload::json($request->get('config_logs')),
            'config_files' => EggPayload::json($request->get('config_files')),
            'features' => (array) $request->get('features', []),
            'file_denylist' => (array) $request->get('file_denylist', []),
            'force_outgoing_ip' => (bool) $request->get('force_outgoing_ip', false),
        ];

        $rules = collect(Egg::getRules())
            ->only([
                'nest_id', 'name', 'description', 'startup', 'docker_images', 'config_from',
                'config_stop', 'config_startup', 'config_logs', 'config_files', 'features',
                'file_denylist', 'force_outgoing_ip',
            ])
            ->all();

        $validated = Validator::make($data, $rules)->validate();

        /** @var Egg $egg */
        $egg = $this->eggs->handle($validated);

        return Response::structured([
            'egg' => AdminPresenter::egg($egg),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'nest_id' => $schema->integer()->description('Nest ID.')->required(),
            'name' => $schema->string()->description('Egg name.')->required(),
            'description' => $schema->string()->description('Optional description.')->nullable(),
            'startup' => $schema->string()->description('Default startup command.')->required(),
            'docker_images' => $schema->array()
                ->description('Docker images, optionally as label|image.')
                ->items($schema->string())
                ->min(1)
                ->required(),
            'config_from' => $schema->integer()->description('Copy the configuration from this egg ID.')->nullable(),
            'config_stop' => $schema->string()->description('Stop command, required when config_from is omitted.')->nullable(),
            'config_startup' => $schema->string()->description('Startup configuration JSON.')->nullable(),
            'config_logs' => $schema->string()->description('Log configuration JSON.')->nullable(),
            'config_files' => $schema->string()->description('Configuration files JSON.')->nullable(),
            'features' => $schema->array()->description('Egg features.')->items($schema->string())->nullable(),
            'file_denylist' => $schema->array()->description('Files that cannot be edited.')->items($schema->string())->nullable(),
            'force_outgoing_ip' => $schema->boolean()->description('Force the outgoing IP for the server.')->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
