<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Users\UserCreationService;

#[Description('Create a user account. Requires a root administrator.')]
class CreateUserTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private UserCreationService $users,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $data = [
            'email' => $request->get('email'),
            'username' => $request->get('username'),
            'name_first' => $request->get('name_first'),
            'name_last' => $request->get('name_last'),
            'password' => $request->get('password'),
            'root_admin' => (bool) $request->get('root_admin', false),
        ];

        if (!is_null($request->get('language'))) {
            $data['language'] = $request->get('language');
        }

        $rules = collect(User::getRules())
            ->only(['email', 'username', 'name_first', 'name_last', 'password', 'root_admin', 'language'])
            ->all();

        $validated = Validator::make($data, $rules)->validate();

        /** @var User $user */
        $user = $this->users->handle($validated);

        return Response::structured([
            'user' => AdminPresenter::user($user),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'email' => $schema->string()->description('Email address.')->required(),
            'username' => $schema->string()->description('Unique username.')->required(),
            'name_first' => $schema->string()->description('First name.')->required(),
            'name_last' => $schema->string()->description('Last name.'),
            'password' => $schema->string()->description('Initial password. A reset link is emailed when omitted.'),
            'root_admin' => $schema->boolean()->description('Grant root administrator access.')->default(false),
            'language' => $schema->string()->description('Panel language code, for example en-US.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
