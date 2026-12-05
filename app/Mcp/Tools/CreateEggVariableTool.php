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
use Pterodactyl\Services\Eggs\Variables\VariableCreationService;

#[Description('Create a variable for an egg. Requires a root administrator.')]
class CreateEggVariableTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private VariableCreationService $variables,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $egg = $this->findEgg($request->get('egg'));

        $options = [];
        if ((bool) $request->get('user_viewable', false)) {
            $options[] = 'user_viewable';
        }
        if ((bool) $request->get('user_editable', false)) {
            $options[] = 'user_editable';
        }

        $data = [
            'name' => $request->get('name'),
            'description' => $request->get('description', ''),
            'env_variable' => $request->get('env_variable'),
            'default_value' => $request->get('default_value', ''),
            'rules' => $request->get('rules'),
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

        /** @var EggVariable $variable */
        $variable = $this->variables->handle($egg->id, $validated);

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
            'name' => $schema->string()->description('Variable name.')->required(),
            'description' => $schema->string()->description('Optional description.'),
            'env_variable' => $schema->string()->description('Environment variable name.')->required(),
            'default_value' => $schema->string()->description('Default value.')->default(''),
            'rules' => $schema->string()->description('Laravel validation rules.')->required(),
            'user_viewable' => $schema->boolean()->description('Show to users.')->default(false),
            'user_editable' => $schema->boolean()->description('Allow users to edit it.')->default(false),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
