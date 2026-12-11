<?php

namespace Pterodactyl\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\Server\Prompt;
use Pterodactyl\Models\Server;
use Laravel\Mcp\Server\Prompts\Argument;
use Laravel\Mcp\Server\Contracts\Completable;
use Pterodactyl\Mcp\Support\CompletesServers;
use Pterodactyl\Mcp\Support\RequiresReadScope;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Review a game server for backups, schedules, permissions and resource risks.')]
class AuditServerPrompt extends Prompt implements Completable
{
    use CompletesServers;
    use RequiresReadScope;

    protected string $name = 'audit-server';

    protected string $title = 'Audit Server';

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw ValidationException::withMessages(['auth' => __('exceptions.mcp.account_required')]);
        }

        $this->ensureReadScope($user);

        $validated = $request->validate([
            'server' => ['required', 'string'],
            'focus' => ['nullable', 'string'],
        ]);

        $server = Server::query()
            ->with(['node', 'egg'])
            ->where('uuid', $validated['server'])
            ->first();

        if (
            is_null($server)
            || (!$user->root_admin && $user->id !== $server->owner_id
                && !$server->subusers()->where('user_id', $user->id)->exists())
        ) {
            throw ValidationException::withMessages(['server' => __('exceptions.mcp.server_not_found')]);
        }

        $focus = trim($validated['focus'] ?? '');

        return Response::text(implode("\n", [
            sprintf('Audit the Pterodactyl server "%s" (UUID: %s).', $server->name, $server->uuid),
            sprintf('Focus: %s', $focus !== '' ? $focus : 'general operational health'),
            '',
            'Collect evidence with read-only tools:',
            '- get-server, get-server-startup and get-server-resources for configuration and limits.',
            '- list-schedules and list-schedules with their tasks for automation gaps.',
            '- list-backups to confirm backups exist, are recent and successful.',
            '- list-subusers to review who has access and which permissions they hold.',
            '- list-databases and list-allocations to detect unused or missing resources.',
            '- get-server-activity to review recent changes.',
            '',
            'Return a short report with:',
            '1. Findings ordered by severity (critical, high, medium, low).',
            '2. Concrete evidence for each finding (tool output).',
            '3. A safe recommended action for each finding.',
            '',
            'Never change configuration during an audit. Ask before taking any write action.',
        ]));
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument('server', 'UUID of the server to audit.', true),
            new Argument('focus', 'Optional area to focus on, such as backups or permissions.', false),
        ];
    }
}
