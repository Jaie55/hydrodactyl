<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the users registered on the panel. Requires a root administrator.')]
#[IsReadOnly]
class ListUsersTool extends AdminTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $query = User::query();

        $search = trim((string) ($request->get('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('name_first', 'like', "%{$search}%")
                    ->orWhere('name_last', 'like', "%{$search}%");
            });
        }

        $rootAdmin = $request->get('root_admin', null);
        if (is_bool($rootAdmin)) {
            $query->where('root_admin', $rootAdmin);
        }

        $total = (clone $query)->count();
        $limit = min(max((int) $request->get('limit', 50), 1), 100);
        $offset = max((int) $request->get('offset', 0), 0);

        $users = $query->orderBy('id')->offset($offset)->limit($limit)->get();

        return Response::structured([
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'users' => $users->map(fn (User $user) => AdminPresenter::user($user))->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Match against username, email or name.'),
            'root_admin' => $schema->boolean()->description('Only list root administrators or regular users.'),
            'limit' => $schema->integer()->description('Maximum number of users to return (1-100).')->default(50),
            'offset' => $schema->integer()->description('Number of users to skip.')->default(0),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->integer(),
            'limit' => $schema->integer(),
            'offset' => $schema->integer(),
            'users' => $schema->array()->items($schema->object()),
        ];
    }
}
