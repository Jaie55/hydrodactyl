<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Facades\Activity;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Mcp\Support\ElytraJobAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Elytra\ElytraJobService;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Cancel an Elytra job.')]
#[IsDestructive]
class CancelElytraJobTool extends ServerTool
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

        $jobId = (string) $request->get('job_id');

        try {
            $job = $this->jobs->getJobStatus($server, $jobId);
        } catch (DisplayException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Failed to read an Elytra job from MCP.', ['server_id' => $server->id, 'job_id' => $jobId, 'error' => $exception->getMessage()]);
            throw new DisplayException(__('exceptions.mcp.internal_error'), $exception);
        }

        if (is_null($job)) {
            throw new DisplayException(__('exceptions.mcp.job_not_found'));
        }

        $handler = ElytraJobAccess::handler($this->jobs, (string) $job['type']);
        $permissions = ElytraJobAccess::authorize($user, $server, $job, $handler, 'cancel');

        foreach ($permissions as $permission) {
            $this->recordPermissionCheck($server, $permission);
        }

        try {
            $result = $this->jobs->cancelJob($server, $jobId);
        } catch (DisplayException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Failed to cancel an Elytra job from MCP.', ['server_id' => $server->id, 'job_id' => $jobId, 'error' => $exception->getMessage()]);
            throw new DisplayException(__('exceptions.mcp.internal_error'), $exception);
        }

        Activity::event('job:cancel')
            ->subject($server)
            ->property('job_id', $jobId)
            ->log();

        return Response::structured([
            'uuid' => $server->uuid,
            'job' => $result,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()->description('The UUID of the server.')->required(),
            'job_id' => $schema->string()->description('The Elytra job UUID.')->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
