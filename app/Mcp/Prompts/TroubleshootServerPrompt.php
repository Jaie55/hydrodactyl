<?php

namespace Pterodactyl\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\Server\Prompt;
use Pterodactyl\Models\Server;
use Laravel\Mcp\Server\Prompts\Argument;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Guide an investigation of a game server problem using the available MCP tools.')]
class TroubleshootServerPrompt extends Prompt
{
    protected string $name = 'troubleshoot-server';

    protected string $title = 'Troubleshoot Server';

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw new JsonRpcException(__('exceptions.mcp.account_required'), -32602);
        }

        $server = Server::query()
            ->with(['node', 'egg', 'allocation'])
            ->where('uuid', (string) $request->get('server'))
            ->first();

        if (
            is_null($server)
            || (!$user->root_admin && $user->id !== $server->owner_id
                && !$server->subusers()->where('user_id', $user->id)->exists())
        ) {
            throw new JsonRpcException(__('exceptions.mcp.server_not_found'), -32602);
        }

        $issue = trim((string) $request->get('issue'));

        return Response::text(implode("\n", [
            sprintf('Troubleshoot the Pterodactyl server "%s" (UUID: %s).', $server->name, $server->uuid),
            '',
            sprintf('Current state: %s on node %s using the "%s" egg.', $server->status ?? 'running', $server->node->name, $server->egg->name),
            sprintf('Primary allocation: %s:%d.', $server->allocation->ip, $server->allocation->port),
            '',
            'Reported issue:',
            $issue !== '' ? $issue : 'The user has not described the issue yet. Ask for the observed symptoms and when they started.',
            '',
            'Investigate in this order:',
            '1. Call get-server and get-server-resources to confirm the server state and limits.',
            '2. Call get-server-logs and look for exceptions, crashes or out-of-memory errors near the end.',
            '3. Call list-schedules and list-backups to check recent automated actions.',
            '4. If the server is online, call get-server-tps and send-console-command only when the user explicitly asks for a command.',
            '5. Summarize the most likely cause and the smallest safe fix.',
            '',
            'Do not run destructive actions, restore backups or delete files without explicit confirmation.',
        ]));
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument('server', 'UUID of the server to troubleshoot.', true),
            new Argument('issue', 'Description of the problem the user is seeing.', true),
        ];
    }
}
