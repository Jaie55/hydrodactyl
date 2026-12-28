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
use Pterodactyl\Facades\Activity;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Mcp\Support\McpScopes;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Mcp\Support\ToolInputValidator;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

abstract class ServerTool extends Tool
{
    /**
     * Authorization and state checks used by the tool, replayed before a
     * cached idempotent response is returned.
     *
     * @var array<int, array{server: string, permission: ?string, require_available: bool}>
     */
    private array $cacheChecks = [];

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

                if (is_array($cached) && array_key_exists('content', $cached) && is_array($cached['content'])) {
                    $this->revalidateCache($request, $cached['checks'] ?? []);

                    return Response::structured($cached['content']);
                }

                if (!Cache::add($idempotency['lock'], true, 900)) {
                    throw new DisplayException(__('exceptions.mcp.idempotency_in_progress'));
                }

                $locked = true;
            }

            $this->cacheChecks = [];
            $response = $this->execute($request);

            if (
                $this instanceof AdminTool
                && !$this->hasAttribute(IsReadOnly::class)
                && !$this->dryRun($request)
                && $this->isSuccessful($response)
            ) {
                $this->logAdminMutation($request);
            }

            if ($idempotency !== null && $this->isSuccessful($response)) {
                $content = $response instanceof ResponseFactory ? $response->getStructuredContent() : null;

                if (is_array($content)) {
                    Cache::put($idempotency['cache'], [
                        'content' => $content,
                        'checks' => $this->cacheChecks,
                    ], now()->addDay());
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
        if ($this->hasAttribute(IsReadOnly::class) || !$this->cacheable()) {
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
     * Tools that return signed URLs or other short-lived credentials must not
     * serve a cached copy for a day.
     */
    protected function cacheable(): bool
    {
        return true;
    }

    private function revalidateCache(Request $request, mixed $checks): void
    {
        $user = $this->user($request);

        if ($this instanceof AdminTool && !$user->root_admin) {
            throw new DisplayException(__('exceptions.mcp.admin_required'));
        }

        if (!is_array($checks)) {
            return;
        }

        foreach ($checks as $check) {
            if (!is_array($check) || !is_string($check['server'] ?? null)) {
                continue;
            }

            $server = $this->resolveCachedServer($user, $check['server']);

            if (is_null($server)) {
                continue;
            }

            $permission = $check['permission'] ?? null;

            if (is_string($permission) && $permission !== '') {
                $this->access->authorize($user, $server, $permission);
            }

            if (($check['require_available'] ?? false) === true) {
                $this->access->ensureAvailable($server);
            }
        }
    }

    protected function allowMissingCachedServer(): bool
    {
        return false;
    }

    private function logAdminMutation(Request $request): void
    {
        $arguments = $request->all();
        unset($arguments['idempotency_key'], $arguments['dry_run']);

        if (isset($arguments['values']) && is_array($arguments['values'])) {
            foreach ($arguments['values'] as $index => $item) {
                if (
                    is_array($item)
                    && is_string($item['key'] ?? null)
                    && preg_match('/password|secret|token|api[_-]?key/i', $item['key'])
                ) {
                    $arguments['values'][$index]['value'] = '[redacted]';
                }
            }
        }

        $arguments = $this->redactArguments($arguments);
        $event = Activity::event('admin:mcp.' . $this->name());

        $uuid = $request->get('server');
        if (is_string($uuid)) {
            $server = Server::query()->where('uuid', $uuid)->first();
            if ($server) {
                $event->subject($server);
            }
        }

        $event->property([
            'tool' => $this->name(),
            'arguments' => $arguments,
        ])->log();
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function redactArguments(array $arguments): array
    {
        foreach ($arguments as $key => $value) {
            if (preg_match('/password|secret|token|api[_-]?key|logo_base64|content/i', (string) $key)) {
                $arguments[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $arguments[$key] = $this->redactArguments($value);
            }
        }

        return $arguments;
    }

    private function resolveCachedServer(User $user, string $uuid): ?Server
    {
        try {
            return $this->access->resolve($user, $uuid);
        } catch (DisplayException $exception) {
            if ($this->allowMissingCachedServer()) {
                return null;
            }

            throw $exception;
        }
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

        return McpScopes::allows($user, $this->requiredScope());
    }

    /**
     * Enforce the MCP scopes attached to the account API key. Keys without
     * explicit scopes have no MCP access.
     */
    private function ensureScope(Request $request): void
    {
        $user = $request->user();

        if (!$user instanceof User) {
            return;
        }

        McpScopes::ensure($user, $this->scopeForRequest($request));
    }

    protected function scopeForRequest(Request $request): string
    {
        return $this->requiredScope();
    }

    /**
     * @param array<int, mixed> $scopes
     *
     * @return array<int, string>
     */
    protected function effectiveScopes(array $scopes): array
    {
        return McpScopes::effective($scopes);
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

        $this->cacheChecks[] = [
            'server' => $server->uuid,
            'permission' => $permission,
            'require_available' => $requireAvailable,
        ];

        return $server;
    }

    protected function authorizePermission(User $user, Server $server, string $permission): void
    {
        $this->access->authorize($user, $server, $permission);
        $this->recordPermissionCheck($server, $permission);
    }

    protected function recordPermissionCheck(Server $server, string $permission): void
    {
        $this->cacheChecks[] = [
            'server' => $server->uuid,
            'permission' => $permission,
            'require_available' => false,
        ];
    }

    protected function authorizeAction(User $user, Server $server, string $action, ?string $payload = null): void
    {
        $permission = Task::permissionForAction($action, $payload);

        if (!is_null($permission)) {
            $this->authorizePermission($user, $server, $permission);
        }
    }
}
