<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\ElytraJobAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Elytra\ElytraJobService;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the Elytra jobs for a server.')]
#[IsReadOnly]
class ListElytraJobsTool extends ServerTool
{
    public function __construct(ServerAccess $access, private ElytraJobService $jobs)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, null, true);

        ElytraJobAccess::ensureElytra($server);

        $type = $request->get('type');
        $type = is_string($type) && $type !== '' ? $type : null;
        $status = $request->get('status');
        $status = is_string($status) && $status !== '' ? $status : null;

        if (!is_null($type)) {
            $handler = ElytraJobAccess::handler($this->jobs, $type);
            ElytraJobAccess::authorize($user, $server, ['type' => $type], $handler, 'index');
        }

        $jobs = $this->jobs->listJobs($server, $type, $status);

        if (is_null($type)) {
            $types = array_unique(array_map(fn (array $job): string => (string) $job['type'], $jobs));

            foreach ($types as $jobType) {
                $handler = ElytraJobAccess::handler($this->jobs, $jobType);
                ElytraJobAccess::authorize($user, $server, ['type' => $jobType], $handler, 'index');
            }
        }

        return Response::structured([
            'uuid' => $server->uuid,
            'jobs' => $jobs,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()->description('The UUID of the server.')->required(),
            'type' => $schema->string()->description('Only list jobs of this type.'),
            'status' => $schema->string()->description('Only list jobs in this status.'),
        ];
    }
}
