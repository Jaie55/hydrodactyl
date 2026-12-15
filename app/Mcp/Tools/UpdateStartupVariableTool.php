<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Servers\StartupCommandService;
use Pterodactyl\Repositories\Eloquent\ServerVariableRepository;

#[Description('Update the value of an editable server startup variable.')]
class UpdateStartupVariableTool extends ServerTool
{
    public function __construct(
        ServerAccess $access,
        private ServerVariableRepository $variables,
        private StartupCommandService $startup,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_STARTUP_UPDATE, true);

        /** @var EggVariable|null $variable */
        $variable = $server->variables()
            ->where('env_variable', (string) $request->get('key'))
            ->first();

        if (is_null($variable) || !$variable->user_viewable) {
            throw new DisplayException(__('exceptions.client.startup.variable_missing'));
        }

        if (!$variable->user_editable) {
            throw new DisplayException(__('exceptions.client.startup.variable_read_only'));
        }

        $value = (string) ($request->get('value') ?? '');

        $request->validate(['value' => $variable->rules]);

        $original = $variable->server_value;

        $this->variables->updateOrCreate([
            'server_id' => $server->id,
            'variable_id' => $variable->id,
        ], [
            'variable_value' => $value,
        ]);

        $variable = $variable->refresh();
        $variable->server_value = $value;

        $startup = $this->startup->handle($server);

        if ($original !== $value) {
            Activity::event('server:startup.edit')
                ->subject($server, $variable)
                ->property([
                    'variable' => $variable->env_variable,
                    'old' => $original,
                    'new' => $value,
                ])
                ->log();
        }

        return Response::structured([
            'uuid' => $server->uuid,
            'variable' => [
                'name' => $variable->name,
                'env_variable' => $variable->env_variable,
                'server_value' => $value,
                'is_editable' => $variable->user_editable,
            ],
            'startup_command' => $startup,
            'raw_startup_command' => $server->startup,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'key' => $schema->string()
                ->description('The environment variable name, for example SERVER_JARFILE.')
                ->required(),
            'value' => $schema->string()
                ->description('The new variable value.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
