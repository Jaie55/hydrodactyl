<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Tool;
use Pterodactyl\Models\Task;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Mcp\Support\ToolInputValidator;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

abstract class ServerTool extends Tool
{
    public function __construct(protected ServerAccess $access)
    {
        $base = Str::replaceLast('Tool', '', class_basename(static::class));

        $this->name = Str::kebab($base);
        $this->title = Str::headline($base);
    }

    final public function handle(Request $request): Response|ResponseFactory
    {
        $idempotency = null;
        $locked = false;

        try {
            $this->ensureScope($request);
            ToolInputValidator::validate($this->toArray()['inputSchema'], $request->all());

            $idempotency = $this->idempotency($request);

            if ($idempotency !== null) {
                $cached = Cache::get($idempotency['cache']);

                if (is_array($cached)) {
                    return Response::structured($cached);
                }

                if (!Cache::add($idempotency['lock'], true, 60)) {
                    throw new DisplayException(__('exceptions.mcp.idempotency_in_progress'));
                }

                $locked = true;
            }

            $response = $this->execute($request);

            if ($idempotency !== null && $this->isSuccessful($response)) {
                $content = $response instanceof ResponseFactory ? $response->getStructuredContent() : null;

                if (is_array($content)) {
                    Cache::put($idempotency['cache'], $content, now()->addDay());
                }
            }

            return $response;
        } catch (DisplayException $exception) {
            return Response::error($exception->getMessage());
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            return Response::error(is_string($message) ? $message : $exception->getMessage());
        } catch (HttpExceptionInterface $exception) {
            return Response::error($exception->getMessage() ?: class_basename($exception));
        } finally {
            if ($locked) {
                Cache::forget($idempotency['lock']);
            }
        }
    }

    /**
     * @return array{cache: string, lock: string}|null
     */
    private function idempotency(Request $request): ?array
    {
        if ($this->hasAttribute(IsReadOnly::class)) {
            return null;
        }

        $key = trim((string) $request->get('idempotency_key', ''));

        if ($key === '') {
            return null;
        }

        if (mb_strlen($key) > 255) {
            throw new DisplayException(__('exceptions.mcp.idempotency_key_invalid'));
        }

        $arguments = $request->all();
        unset($arguments['idempotency_key']);

        $encoded = json_encode($arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($encoded === false) {
            throw new DisplayException(__('exceptions.mcp.idempotency_key_invalid'));
        }

        $user = $request->user();
        $base = sprintf(
            'mcp:idempotency:%s:%s:%s:%s',
            $user instanceof User ? $user->getAuthIdentifier() : 'guest',
            $this->name(),
            hash('sha256', $key),
            hash('sha256', $encoded),
        );

        return ['cache' => $base, 'lock' => $base . ':lock'];
    }

    private function isSuccessful(Response|ResponseFactory $response): bool
    {
        if ($response instanceof Response) {
            return !$response->isError();
        }

        return !$response->responses()->contains(fn (Response $item): bool => $item->isError());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $definition = parent::toArray();
        $definition['inputSchema']['additionalProperties'] = false;

        return $definition;
    }

    /**
     * Hide tools the current API key cannot use, and admin tools for
     * accounts that are not root administrators. tools/list is allowed to
     * vary by the authorization presented on the request.
     */
    public function shouldRegister(): bool
    {
        $user = request()->user();

        if (!$user instanceof User) {
            return true;
        }

        if ($this instanceof AdminTool && !$user->root_admin) {
            return false;
        }

        $stored = data_get($user->currentAccessToken(), 'mcp_scopes');

        if (is_null($stored)) {
            return true;
        }

        return in_array($this->requiredScope(), $this->effectiveScopes((array) $stored), true);
    }

    /**
     * Enforce the MCP scopes attached to the account API key, when it has any.
     *
     * A key without scopes keeps full access, matching the behaviour before
     * scopes existed. A key with scopes only reaches the tools they cover.
     */
    private function ensureScope(Request $request): void
    {
        $user = $request->user();

        if (!$user instanceof User) {
            return;
        }

        $stored = data_get($user->currentAccessToken(), 'mcp_scopes');

        if (is_null($stored)) {
            return;
        }

        $required = $this->requiredScope();

        if (!in_array($required, $this->effectiveScopes((array) $stored), true)) {
            throw new DisplayException(__('exceptions.mcp.scope_denied', ['scope' => $required]));
        }
    }

    /**
     * @param array<int, mixed> $scopes
     *
     * @return array<int, string>
     */
    protected function effectiveScopes(array $scopes): array
    {
        $scopes = array_values(array_filter($scopes, 'is_string'));

        return match (true) {
            in_array('admin', $scopes, true) => ['read', 'write', 'destructive', 'admin'],
            in_array('destructive', $scopes, true) => ['read', 'write', 'destructive'],
            in_array('write', $scopes, true) => ['read', 'write'],
            default => in_array('read', $scopes, true) ? ['read'] : [],
        };
    }

    private function requiredScope(): string
    {
        if ($this instanceof AdminTool) {
            return 'admin';
        }

        if ($this->hasAttribute(IsDestructive::class)) {
            return 'destructive';
        }

        if ($this->hasAttribute(IsReadOnly::class)) {
            return 'read';
        }

        return 'write';
    }

    private function hasAttribute(string $attribute): bool
    {
        return (new \ReflectionClass($this))->getAttributes($attribute) !== [];
    }

    abstract protected function execute(Request $request): Response|ResponseFactory;

    protected function dryRun(Request $request): bool
    {
        return filter_var($request->get('dry_run', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function dryRunResponse(array $payload): ResponseFactory
    {
        return Response::structured([
            'dry_run' => true,
            'message' => __('exceptions.mcp.dry_run'),
            ...$payload,
        ]);
    }

    protected function user(Request $request): User
    {
        $user = $request->user();

        if (!$user instanceof User) {
            throw new DisplayException(__('exceptions.mcp.account_required'));
        }

        return $user;
    }

    protected function server(Request $request, ?string $permission = null, bool $requireAvailable = false): Server
    {
        $user = $this->user($request);
        $server = $this->access->resolve($user, (string) $request->get('server'));

        if (!is_null($permission)) {
            $this->access->authorize($user, $server, $permission);
        }

        if ($requireAvailable) {
            $this->access->ensureAvailable($server);
        }

        return $server;
    }

    protected function authorizeAction(User $user, Server $server, string $action, ?string $payload = null): void
    {
        $permission = Task::permissionForAction($action, $payload);

        if (!is_null($permission) && $user->cannot($permission, $server)) {
            throw new DisplayException(__('exceptions.mcp.permission_denied', ['permission' => $permission]));
        }
    }
}
