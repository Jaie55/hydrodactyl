<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Rules\Username;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\SubuserPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Mcp\Support\SubuserPermissions;
use Pterodactyl\Services\Subusers\SubuserCreationService;

#[Description('Grant a user access to a server with the given permissions.')]
class CreateSubuserTool extends ServerTool
{
    public function __construct(ServerAccess $access, private SubuserCreationService $subusers)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_USER_CREATE, true);

        $email = (string) $request->get('email');
        $emailRules = ['required', 'string', 'between:1,191'];

        if (!preg_match('/^.+@.+\..+$/', $email)) {
            $emailRules[] = new Username();
        }

        Validator::make(['email' => $email], ['email' => $emailRules], [
            'email.p_username' => __('exceptions.subusers.invalid_username_hint'),
        ])->validate();

        $requested = (array) $request->get('permissions', []);
        SubuserPermissions::ensureAssignable($user, $server, $requested);
        $permissions = SubuserPermissions::clean($requested);

        foreach ($permissions as $permission) {
            $this->recordPermissionCheck($server, $permission);
        }

        $subuser = $this->subusers->handle($server, $email, $permissions);

        Activity::event('server:subuser.create')
            ->subject($server, $subuser->user)
            ->property(['email' => $email, 'permissions' => $permissions])
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'subuser' => SubuserPresenter::present($subuser),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'email' => $schema->string()
                ->description('Email or username of the account to add.')
                ->required(),
            'permissions' => $schema->array()
                ->description('Permission keys to grant, for example control.console or file.read.')
                ->items($schema->string())
                ->default([]),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
