<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Software\SoftwareUpdateService;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\Software\GetSoftwareUpdateRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Software\DismissSoftwareUpdateRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Software\ChangeSoftwareChannelRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Software\UpdateSoftwareRequest;

class SoftwareUpdateController extends ClientApiController
{
    public function __construct(private SoftwareUpdateService $service)
    {
        parent::__construct();
    }

    public function status(GetSoftwareUpdateRequest $request, Server $server): JsonResponse
    {
        $refresh = $request->boolean('refresh');

        if ($refresh) {
            $key = 'software-update-refresh:' . $server->id . ':' . $request->user()->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                $seconds = max(1, RateLimiter::availableIn($key));

                return new JsonResponse([
                    'errors' => [[
                        'code' => 'TooManyRequestsHttpException',
                        'status' => '429',
                        'detail' => __('ui.server.software.update.check_rate_limited', ['seconds' => $seconds]),
                    ]],
                    'retry_after' => $seconds,
                ], 429, ['Retry-After' => (string) $seconds]);
            }
            RateLimiter::hit($key, 60);
        }

        return new JsonResponse($this->service->status($server, $refresh));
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

    public function channel(ChangeSoftwareChannelRequest $request, Server $server): JsonResponse
    {
        $shouldBackup = $request->boolean('should_backup');
        $channel = (string) $request->input('channel');
        $result = $this->service->changeChannel($server, $request->user(), $channel, $shouldBackup);

        Activity::event('server:software.change-queued')
            ->property([
                'operation_id' => $result['operation_id'],
                'from_egg' => $server->egg_id,
                'to_egg' => $server->egg_id,
                'should_backup' => $shouldBackup,
                'should_wipe' => false,
                'software_update' => true,
                'software_channel' => $channel,
            ])
            ->log();

        return new JsonResponse($result, Response::HTTP_ACCEPTED);
    }
}
