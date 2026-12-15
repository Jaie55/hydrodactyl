<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Carbon\CarbonImmutable;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Enums\Daemon\JwtScope;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Services\Nodes\NodeJWTService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Return a signed URL to download a file from a server.')]
#[IsReadOnly]
class GetFileDownloadUrlTool extends ServerTool
{
    public function __construct(ServerAccess $access, private NodeJWTService $jwt)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_FILE_READ_CONTENT, true);
        $request->validate([
            'file' => ['required', 'string', 'max:4096'],
        ]);

        $file = (string) $request->get('file');

        $token = $this->jwt
            ->setExpiresAt(CarbonImmutable::now()->addMinutes(15))
            ->setUser($user)
            ->setClaims([
                'file_path' => $file,
                'server_uuid' => $server->uuid,
            ])
            ->setScopes(JwtScope::FileDownload)
            ->handle($server->node, $user->id . $server->uuid);

        Activity::event('server:file.download')->subject($server)->property('file', $file)->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'file' => $file,
            'url' => sprintf(
                '%s/download/file?token=%s',
                $server->node->getBrowserConnectionAddress(),
                $token->toString()
            ),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'file' => $schema->string()
                ->description('Absolute file path from the server root.')
                ->required(),
        ];
    }
}
