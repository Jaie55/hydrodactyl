<?php

namespace Pterodactyl\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Pterodactyl\Models\User;
use Laravel\Mcp\Server\Prompt;
use Pterodactyl\Models\Permission;
use Laravel\Mcp\Server\Prompts\Argument;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Contracts\Completable;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\RequiresReadScope;
use Pterodactyl\Mcp\Support\CompletesServerArguments;

#[Description('Inspect a server database and explain its access details.')]
class InspectDatabasePrompt extends Prompt implements Completable
{
    use CompletesServerArguments;
    use RequiresReadScope;

    protected string $name = 'inspect-database';

    protected string $title = 'Inspect Database';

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
            'database' => ['required', 'integer'],
        ]);

        try {
            $server = $this->access->resolve($user, $validated['server']);
            $this->access->authorize($user, $server, Permission::ACTION_DATABASE_READ);
            $database = $this->access->database($server, (int) $validated['database']);
        } catch (DisplayException $exception) {
            throw ValidationException::withMessages(['database' => $exception->getMessage()]);
        }

        return Response::text(implode("\n", [
            sprintf('Inspect the database "%s" on the server "%s" (UUID: %s).', $database->database, $server->name, $server->uuid),
            '',
            'Use list-databases to confirm the host, username and connection limits.',
            'Only call get-database-credentials when the user explicitly needs the password, and do not repeat it in the final summary.',
            '',
            'Then explain:',
            '1. Which host and port the database uses.',
            '2. Whether connections are allowed from the expected location.',
            '3. Whether the database is close to its connection limit.',
            '',
            'Do not rotate the password or delete the database without explicit confirmation. When confirmed, use rotate-database-password or delete-database with an idempotency_key.',
        ]));
    }

    /**
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument('server', 'UUID of the server that owns the database.', true),
            new Argument('database', 'ID of the database to inspect.', true),
        ];
    }
}
