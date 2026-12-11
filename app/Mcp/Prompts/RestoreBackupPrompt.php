<?php

namespace Pterodactyl\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Mcp\Support\RequiresReadScope;
use Laravel\Mcp\Server\Contracts\Completable;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\CompletesServerArguments;

#[Description('Guide a safe restore of a server backup.')]
class RestoreBackupPrompt extends Prompt implements Completable
{
    use CompletesServerArguments;
    use RequiresReadScope;

    protected string $name = 'restore-backup';

    protected string $title = 'Restore Backup';

    public function __construct(private ServerAccess $access)
    {
    }

    public function handle(Request $request): Response
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw ValidationException::withMessages(['auth' => __('exceptions.mcp.account_required')]);
        }

        $this->ensureReadScope($user);

        $validated = $request->validate([
            'server' => ['required', 'string'],
            'backup' => ['required', 'string'],
            'truncate' => ['nullable', 'boolean'],
        ]);

        try {
            $server = $this->access->resolve($user, $validated['server']);
            $this->access->authorize($user, $server, Permission::ACTION_BACKUP_READ);
            $backup = $this->access->backup($server, $validated['backup']);
        } catch (DisplayException $exception) {
            throw ValidationException::withMessages(['backup' => $exception->getMessage()]);
        }

        $truncate = (bool) ($validated['truncate'] ?? false);

        return Response::text(implode("\n", [
            sprintf('Restore the backup "%s" on the server "%s" (UUID: %s).', $backup->name, $server->name, $server->uuid),
            sprintf('Truncate the server directory before restoring: %s.', $truncate ? 'yes' : 'no'),
            '',
            'Follow this order:',
            '1. Call get-server-context to confirm the current state, resources and recent backups.',
            '2. Call restore-backup with dry_run=true, backup_uuid and truncate, and show the preview.',
            '3. Ask for explicit confirmation that existing files may be replaced.',
            '4. Call restore-backup with dry_run=false and an idempotency_key.',
            '5. Poll get-server until the restore finishes, then call get-server-resources.',
            '',
            'Never restore without explicit confirmation. If the server is running, explain that it may be stopped.',
        ]));
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument('server', 'UUID of the server that owns the backup.', true),
            new Argument('backup', 'UUID of the backup to restore.', true),
            new Argument('truncate', 'Whether to delete files that are not in the backup.', false),
        ];
    }
}
