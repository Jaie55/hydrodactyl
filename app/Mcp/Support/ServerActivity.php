<?php

namespace Pterodactyl\Mcp\Support;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class ServerActivity
{
    /**
     * Base query for a server's activity log, mirroring the panel's server
     * activity endpoint, including the optional hidden-admin filter.
     */
    public static function query(Server $server): Builder
    {
        $query = $server->activity()->getQuery();
        $query->whereNotIn('activity_logs.event', ActivityLog::DISABLED_EVENTS);

        if (config('activity.hide_admin_activity')) {
            $subusers = $server->subusers()->pluck('user_id')->merge($server->owner_id);

            $query->select('activity_logs.*')
                ->leftJoin('users', function (JoinClause $join) {
                    $join->on('users.id', 'activity_logs.actor_id')
                        ->where('activity_logs.actor_type', (new User())->getMorphClass());
                })
                ->where(function (Builder $builder) use ($subusers) {
                    $builder->whereNull('users.id')
                        ->orWhere('users.root_admin', 0)
                        ->orWhereIn('users.id', $subusers);
                });
        }

        return $query;
    }

    /**
     * Activity properties with the client IP masked unless the viewer is the actor,
     * matching ActivityLogTransformer.
     *
     * @return array<string, mixed>
     */
    public static function properties(ActivityLog $log, User $viewer): array
    {
        $properties = $log->properties?->toArray() ?? [];

        if (array_key_exists('ip', $properties) && !optional($log->actor)->is($viewer)) {
            $properties['ip'] = '[hidden]';
        }

        return $properties;
    }
}
