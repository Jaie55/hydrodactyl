<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Mcp\Support\ServerActivity;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read the activity log for a server.')]
#[IsReadOnly]
class GetServerActivityTool extends ServerTool
{
    protected function execute(Request $request): Response|ResponseFactory
    {
        $user = $this->user($request);
        $server = $this->server($request, Permission::ACTION_ACTIVITY_READ, true);

        $perPage = min(max((int) $request->get('per_page', 25), 1), 100);
        $page = max((int) $request->get('page', 1), 1);
        $event = $request->get('event');

        $query = ServerActivity::query($server)
            ->with('actor')
            ->orderByDesc('activity_logs.timestamp');

        if (is_string($event) && $event !== '') {
            $query->where('activity_logs.event', 'like', '%' . $event . '%');
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return Response::structured([
            'uuid' => $server->uuid,
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'entries' => collect($paginator->items())->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'description' => $log->description,
                'properties' => (object) ServerActivity::properties($log, $user),
                'timestamp' => $log->timestamp->toAtomString(),
                'is_api' => !is_null($log->api_key_id),
                'is_mcp' => (bool) $log->is_mcp,
                'actor' => $log->actor instanceof User ? [
                    'id' => $log->actor->id,
                    'username' => $log->actor->username,
                    'email' => $log->actor->email,
                    'name' => trim($log->actor->name_first . ' ' . $log->actor->name_last),
                ] : null,
            ])->values()->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'per_page' => $schema->integer()
                ->description('Number of entries per page (1-100).')
                ->default(25),
            'page' => $schema->integer()
                ->description('Page number, starting at 1.')
                ->default(1),
            'event' => $schema->string()
                ->description('Optional event name filter, for example server:power.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'total' => $schema->integer(),
            'per_page' => $schema->integer(),
            'current_page' => $schema->integer(),
            'last_page' => $schema->integer(),
            'entries' => $schema->array()->items($schema->object([
                'id' => $schema->integer(),
                'event' => $schema->string(),
                'description' => $schema->string()->nullable(),
                'properties' => $schema->object(),
                'timestamp' => $schema->string(),
                'is_api' => $schema->boolean(),
                'is_mcp' => $schema->boolean(),
                'actor' => $schema->object([
                    'id' => $schema->integer(),
                    'username' => $schema->string(),
                    'email' => $schema->string(),
                    'name' => $schema->string(),
                ])->nullable(),
            ])),
        ];
    }
}
