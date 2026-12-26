<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareUpdateService;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\Software\GetSoftwareUpdateRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Software\DismissSoftwareUpdateRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Software\UpdateSoftwareRequest;

class SoftwareUpdateController extends ClientApiController
{
    public function __construct(private SoftwareUpdateService $service)
    {
        parent::__construct();
    }

    public function status(GetSoftwareUpdateRequest $request, Server $server): JsonResponse
    {
        return new JsonResponse($this->service->status($server, $request->boolean('refresh')));
    }

    public function dismiss(DismissSoftwareUpdateRequest $request, Server $server): JsonResponse
    {
        return new JsonResponse($this->service->dismiss($server));
    }

    public function update(UpdateSoftwareRequest $request, Server $server): JsonResponse
    {
        $shouldBackup = $request->boolean('should_backup');
        $result = $this->service->update($server, $request->user(), $shouldBackup);

        Activity::event('server:software.change-queued')
            ->property([
                'operation_id' => $result['operation_id'],
                'from_egg' => $server->egg_id,
                'to_egg' => $server->egg_id,
                'should_backup' => $shouldBackup,
                'should_wipe' => false,
                'software_update' => true,
            ])
            ->log();

        return new JsonResponse($result, Response::HTTP_ACCEPTED);
    }
}
