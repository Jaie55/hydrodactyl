<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;

#[Description('Change the Docker image used by a server.')]
class SetDockerImageTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_STARTUP_DOCKER_IMAGE, true);
        $server->loadMissing('egg');

        $image = (string) $request->get('docker_image');

        if (!in_array($image, array_values($server->egg->docker_images), true)) {
            throw new DisplayException(__('exceptions.client.settings.docker_image_invalid'));
        }

        $original = $server->image;
        $server->forceFill(['image' => $image])->saveOrFail();

        if ($original !== $image) {
            Activity::event('server:startup.image')
                ->subject($server)
                ->property(['old' => $original, 'new' => $image])
                ->log();
        }

        return Response::structured([
            'uuid' => $server->uuid,
            'docker_image' => $image,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'docker_image' => $schema->string()
                ->description('One of the Docker images allowed by the server egg.')
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
