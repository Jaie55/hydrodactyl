<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\EggVariable;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Eggs\Variables\VariableUpdateService;

#[Description('Update a variable for an egg. Requires a root administrator.')]
class UpdateEggVariableTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private VariableUpdateService $variables,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $egg = $this->findEgg($request->get('egg'));
        $variable = $this->findEggVariable($egg, (int) $request->get('variable_id'));

        $options = [];
        if ($request->get('user_viewable', (bool) $variable->user_viewable)) {
            $options[] = 'user_viewable';
        }
        if ($request->get('user_editable', (bool) $variable->user_editable)) {
            $options[] = 'user_editable';
        }

        $data = [
            'name' => $request->get('name', $variable->name),
            'description' => $request->get('description', $variable->description),
            'env_variable' => $request->get('env_variable', $variable->env_variable),
            'default_value' => $request->get('default_value', $variable->default_value),
            'rules' => $request->get('rules', $variable->rules),
            'options' => $options,
        ];

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'min:1', 'max:191'],
            'description' => ['sometimes', 'nullable', 'string'],
            'env_variable' => ['required', 'regex:/^[\w]{1,191}$/', 'notIn:' . EggVariable::RESERVED_ENV_NAMES],
            'default_value' => ['present'],
            'rules' => ['bail', 'required', 'string'],
            'options' => ['sometimes', 'array'],
        ])->validate();

        /* @var EggVariable $variable */
        $this->variables->handle($variable, $validated);
        $variable->refresh();

        return Response::structured([
            'egg_id' => $egg->id,
            'variable' => [
                'id' => $variable->id,
                'name' => $variable->name,
                'env_variable' => $variable->env_variable,
                'default_value' => $variable->default_value,
                'user_viewable' => (bool) $variable->user_viewable,
                'user_editable' => (bool) $variable->user_editable,
                'rules' => $variable->rules,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'egg' => $schema->union(['string', 'integer'])->description('Egg ID or UUID.')->required(),
            'variable_id' => $schema->integer()->description('Variable ID.')->required(),
            'name' => $schema->string()->description('Variable name.'),
            'description' => $schema->string()->description('Optional description.'),
            'env_variable' => $schema->string()->description('Environment variable name.'),
            'default_value' => $schema->string()->description('Default value.'),
            'rules' => $schema->string()->description('Laravel validation rules.'),
            'user_viewable' => $schema->boolean()->description('Show to users.'),
            'user_editable' => $schema->boolean()->description('Allow users to edit it.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
