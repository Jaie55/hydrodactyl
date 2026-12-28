<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Users\UserUpdateService;

#[Description('Update a user account. Requires a root administrator.')]
class UpdateUserTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private UserUpdateService $users,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $user = $this->findUser($request->get('user'));

        $missing = new \stdClass();
        $fields = ['email', 'username', 'name_first', 'name_last', 'password', 'root_admin', 'language'];
        $data = [];

        foreach ($fields as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = $value;
            }
        }

        $rules = collect(User::getRulesForUpdate($user))
            ->only(array_keys($data))
            ->all();

        $validated = Validator::make($data, $rules)->validate();

        /** @var User $user */
        $user = DB::transaction(function () use ($user, $validated) {
            if (array_key_exists('root_admin', $validated) && !$validated['root_admin'] && $user->root_admin) {
                $rootAdmins = User::query()->where('root_admin', true)->lockForUpdate()->pluck('id');
                if ($rootAdmins->count() <= 1) {
                    throw new DisplayException(__('exceptions.mcp.last_root_admin'));
                }
            }

            return $this->users
                ->setUserLevel(User::USER_LEVEL_ADMIN)
                ->handle($user, $validated);
        });

        return Response::structured([
            'user' => AdminPresenter::user($user),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'user' => $schema->union(['string', 'integer'])->description('User ID, UUID or email address.')->required(),
            'email' => $schema->string()->description('Email address.'),
            'username' => $schema->string()->description('Unique username.'),
            'name_first' => $schema->string()->description('First name.'),
            'name_last' => $schema->string()->description('Last name.'),
            'password' => $schema->string()->description('New password.'),
            'root_admin' => $schema->boolean()->description('Grant or revoke root administrator access.'),
            'language' => $schema->string()->description('Panel language code, for example en-US.'),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
