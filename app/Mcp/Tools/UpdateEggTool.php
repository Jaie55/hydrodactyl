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
use Pterodactyl\Services\Eggs\EggUpdateService;

#[Description('Update an egg. Requires a root administrator.')]
class UpdateEggTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private EggUpdateService $eggs,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $egg = $this->findEgg($request->get('egg'));

        $missing = new \stdClass();
        $data = [];

        foreach (['name', 'description', 'startup', 'config_from', 'features', 'file_denylist', 'force_outgoing_ip'] as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = $value;
            }
        }

        $images = $request->get('docker_images', $missing);
        if ($images !== $missing) {
            $data['docker_images'] = EggPayload::dockerImages((array) $images);
        }

        foreach (['config_stop', 'config_startup', 'config_logs', 'config_files'] as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = EggPayload::json($value);
            }
        }

        $rules = collect(Egg::getRules())->only(array_keys($data))->all();

        $validated = Validator::make($data, $rules)->validate();

        /* @var Egg $egg */
        $this->eggs->handle($egg, $validated);
        $egg->refresh();

        return Response::structured([
            'egg' => AdminPresenter::egg($egg),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'egg' => $schema->union(['string', 'integer'])->description('Egg ID or UUID.')->required(),
            'name' => $schema->string()->description('Egg name.'),
            'description' => $schema->string()->description('Optional description.'),
            'startup' => $schema->string()->description('Default startup command.'),
            'docker_images' => $schema->array()
                ->description('Docker images, optionally as label|image.')
                ->items($schema->string()),
            'config_from' => $schema->integer()->description('Copy the configuration from this egg ID.'),
            'config_stop' => $schema->string()->description('Stop command.'),
            'config_startup' => $schema->string()->description('Startup configuration JSON.'),
            'config_logs' => $schema->string()->description('Log configuration JSON.'),
            'config_files' => $schema->string()->description('Configuration files JSON.'),
            'features' => $schema->array()->description('Egg features.')->items($schema->string()),
            'file_denylist' => $schema->array()->description('Files that cannot be edited.')->items($schema->string()),
            'force_outgoing_ip' => $schema->boolean()->description('Force the outgoing IP for the server.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
