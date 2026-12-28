# MCP Server

Hydrodactyl ships an optional [Model Context Protocol](https://modelcontextprotocol.io) endpoint that lets AI assistants inspect and manage game servers through the panel.

The server speaks the **`2026-07-28`** protocol revision by default and keeps compatibility with legacy `initialize` clients (`2025-11-25`, `2025-06-18` and `2025-03-26`). Modern clients discover the server with `server/discover` and send their protocol version and capabilities in each request's `_meta`.

The endpoint is **client-scoped**: an assistant acts with the account API key it connects with and can only reach servers that account owns or is a subuser of, with the same permissions the panel enforces everywhere else. Root administrators can use the same tools on any server.

The feature is **disabled by default** and must be enabled from the admin settings.

## Enabling the endpoint

1. Open **Admin → Settings → MCP**.
2. Under **MCP Server**, set the status to **Enabled** and save.
3. Create an account API key in **Account → API Keys**, enable **MCP**, choose the scopes, and copy the full value; it is shown once. The key becomes MCP-only automatically.

The endpoint is available at:

```
https://your-panel.example.com/mcp
```

When the feature is disabled the route returns `404`, even for authenticated requests.

## Protocol compatibility

The endpoint is built on [`laravel/mcp`](https://github.com/laravel/mcp) and implements revision `2026-07-28`:

- Modern clients call `server/discover` and send `_meta` with `io.modelcontextprotocol/protocolVersion` and `io.modelcontextprotocol/clientCapabilities`.
- Modern HTTP requests must also carry the `MCP-Protocol-Version` and `Mcp-Method` headers, plus `Mcp-Name` for `tools/call`, `prompts/get` and `resources/read`. MCP clients handle this automatically.
- Results include `resultType`, `ttlMs` and `cacheScope`, as required by the revision.
- Legacy clients that still start with `initialize` are negotiated down to `2025-11-25`, `2025-06-18` or `2025-03-26` and do not need the modern headers.

`tools/list` only returns `search_tools` and `execute_tools`. Use `search_tools` to browse or search the catalog and `execute_tools` to invoke one or more discovered tools. This keeps the initial tool payload small instead of sending every tool definition at once.

## API key scopes

Every account API key carries explicit **MCP scopes**. Keys created through the API default to `read`; keys created in the account UI start with no MCP access until the MCP toggle is enabled. Legacy keys created before scopes existed are migrated to an empty list and have no MCP access. An explicit `mcp_scopes: null` is rejected when creating a key, and duplicate scopes are rejected. A key can only use the tools, resources, prompts and completions its scopes cover:

| Scope         | Allows                                                                                      |
| ------------- | ------------------------------------------------------------------------------------------- |
| `read`        | Read-only tools, resources, prompts and completions such as `list-servers` or `get-server`. |
| `write`       | `read` plus non-destructive changes such as renaming a server.                              |
| `destructive` | `write` plus power actions, deletes, restores, reinstalls and `set-egg`.                    |
| `admin`       | Everything, including root administrator tools.                                             |

Scopes only affect `/mcp`; the same key continues to work normally against the client API unless it is marked **MCP only**. Enabling MCP marks the key as MCP only automatically. An MCP-only key is rejected by both the client API and the Application API and can only be used at `/mcp`. An empty scope list denies every MCP tool, resource, prompt and completion. `search_tools` only returns the tools the key can actually use, and administrative tools are only returned for root administrators.

There are three separate access levels:

- **Server owner**: full control over that server, subject to the key's MCP scopes.
- **Server subuser**: only the permissions assigned on that server. The MCP tools enforce them exactly like the panel.
- **Panel administrator**: a root administrator. They can use the server tools on any server, and the panel-wide tools when the key includes the `admin` scope.

`admin` means **panel administration**, not server administration. It is only accepted for root administrator accounts. Non-root accounts can still use MCP, but they cannot create keys with the `admin` scope and never see the panel-wide tools.

Scheduling a `command` or `power` task requires the `destructive` scope, and updating a schedule requires `destructive` because it can activate existing destructive tasks. Read-only and write-only keys can still inspect schedules and manage backup tasks.

## Connecting a client

MCP clients authenticate with an MCP-only account API key as a Bearer token:

```
Authorization: Bearer <identifier><secret>
```

Configuration formats vary between clients. A generic remote-server entry looks like this:

```json
{
  "mcpServers": {
    "hydrodactyl": {
      "url": "https://panel.example.com/mcp",
      "headers": {
        "Authorization": "Bearer hydro_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
      }
    }
  }
}
```

Some clients expect an explicit HTTP transport (`"type": "http"`); check your client's documentation. The endpoint speaks JSON-RPC over HTTP POST. `GET` and `DELETE` requests return `405`.

Root administrators can use the same endpoint with an account API key that includes the `admin` scope. That exposes the administrative tools alongside the normal server tools; every other account only sees the tools its own permissions and scopes allow.

The panel also provides a **Connect your AI agent** card in **Settings → Connect your AI agent**. **Copy prompt** copies a ready-to-paste instruction for an AI agent, and **Advanced details** shows the server name, URL and JSON configuration. After creating an API key, the confirmation modal points back to that section.

## Tools

`search_tools` takes a `query` and an optional `limit` (1–50). An empty query browses the catalog. Each result includes the exact tool name, description, input schema, output schema when the tool defines one, and annotations needed to call it. `execute_tools` takes a `calls` array of `{ "name": "...", "arguments": { ... } }` entries and runs them in order, stopping at the first error.

The catalog contains the tools below. Their permission and scope requirements are enforced the same way whether they are called through `execute_tools` or directly.

### Retries and destructive actions

- **`idempotency_key`** is available on every write tool. Send a unique value per logical action; retrying the same call with the same key and arguments returns the cached result instead of repeating the action. Before serving a cached response the tool rechecks the account's scope, the server authorization/permission and the server state, so revoking access prevents a cached result from being returned. A concurrent retry with the same key returns an "in progress" error. Tools that return signed URLs or credentials, such as `get-file-upload-url`, `create-database` and `rotate-database-password`, are never cached.
- **Credential-returning tools and retries:** `create-database` and `rotate-database-password` accept `idempotency_key` for schema consistency, but intentionally do not cache responses because those responses contain plaintext database passwords. A retry repeats the operation: a duplicate `create-database` call can fail because the database already exists, and a repeated `rotate-database-password` call generates a new password again. Agents should disable automatic retries for these two tools, check the database state first (`list-databases` or `get-database-credentials`), and only rotate again after confirming the previous attempt did not complete.
- **`dry_run`** is available on the main destructive tools: `delete-files`, `delete-server`, `restore-backup`, `transfer-server`, `set-server-suspension`, `delete-backup`, `delete-database`, `reinstall-server`, `send-power-action` and `reset-node-token`. Set it to `true` to receive a preview with `dry_run: true` and a `would_*` status. No changes are made.

### Discovery and server information

| Tool                   | Permission          | Description                                                                                                                                                   |
| ---------------------- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `list-servers`         | —                   | Servers the account can access. Root admins can pass `all: true`.                                                                                             |
| `get-account`          | —                   | Authenticated account, role, MCP scopes, MCP-only flag and accessible server counts.                                                                          |
| `get-server`           | -                   | Configuration, limits, node/egg, effective permissions and readable allocations.                                                                              |
| `get-server-context`   | -                   | Compact summary: configuration, permissions, live resources, backups, schedules and recent activity. Sections are filtered by the account's read permissions. |
| `get-server-resources` | -                   | Live state, CPU, memory, disk, network and uptime from the daemon. Rejected while the server is unavailable.                                                  |
| `get-server-startup`   | `startup.read`      | Startup command, Docker images and editable variables.                                                                                                        |
| `get-server-activity`  | `activity.read`     | Paginated activity log for the server, filtered like the panel (hidden admin activity and masked IP properties).                                              |
| `get-server-logs`      | `file.read-content` | Tail of the newest file in `/logs`, or an explicit path.                                                                                                      |
| `get-server-console`   | `websocket.connect` | Short-lived, view-only WebSocket URL and token for the live console. The token only carries `websocket.connect`; use `send-console-command` to run commands.  |
| `get-server-tps`       | `file.read-content` | Latest TPS values parsed from the newest Minecraft log, when present.                                                                                         |

`get-server-context` only includes backups, schedules, activity and their counts when the account has `backup.read`, `schedule.read`, `activity.read`, `database.read`, `user.read` and `allocation.read` respectively. Unauthorized sections are returned as empty arrays and their counts as `null`. It is rejected while the server is unavailable. `get-elytra-job` and `list-elytra-jobs` also require an available server.

`get-server` always returns the primary allocation; the full allocation list is included only when the account has `allocation.read`.

### Files

| Tool                    | Permission          | Description                                   |
| ----------------------- | ------------------- | --------------------------------------------- |
| `list-files`            | `file.read`         | Paginated directory listing.                  |
| `read-file`             | `file.read-content` | Text file contents, truncated to `max_bytes`. |
| `write-file`            | `file.create`       | Create or overwrite a file.                   |
| `create-directory`      | `file.create`       | Create a directory.                           |
| `rename-file`           | `file.update`       | Rename or move a file.                        |
| `delete-files`          | `file.delete`       | Delete one or more files or directories.      |
| `copy-file`             | `file.create`       | Duplicate a file in place.                    |
| `compress-files`        | `file.archive`      | Compress files into an archive.               |
| `decompress-file`       | `file.create`       | Extract an archive.                           |
| `chmod-files`           | `file.update`       | Change octal permissions.                     |
| `get-file-download-url` | `file.read-content` | Signed download URL.                          |
| `get-file-upload-url`   | `file.create`       | Signed upload URL.                            |

### Power, allocations and subusers

| Tool                     | Permission                                                          | Description                            |
| ------------------------ | ------------------------------------------------------------------- | -------------------------------------- |
| `send-power-action`      | `control.start`, `control.stop` (stop or kill) or `control.restart` | Start, stop, restart or kill a server. |
| `send-console-command`   | `control.console`                                                   | Send a command to the server console.  |
| `list-allocations`       | `allocation.read`                                                   | Allocations assigned to the server.    |
| `create-allocation`      | `allocation.create`                                                 | Add an allocation.                     |
| `update-allocation`      | `allocation.update`                                                 | Change the allocation notes.           |
| `set-primary-allocation` | `allocation.update`                                                 | Set the primary allocation.            |
| `delete-allocation`      | `allocation.delete`                                                 | Remove an allocation.                  |
| `list-subusers`          | `user.read`                                                         | Users with access to the server.       |
| `create-subuser`         | `user.create`                                                       | Invite a user and grant permissions.   |
| `update-subuser`         | `user.update`                                                       | Change a subuser's permissions.        |
| `delete-subuser`         | `user.delete`                                                       | Revoke a subuser's access.             |

### Databases, startup and software

| Tool                       | Permission               | Description                                                                          |
| -------------------------- | ------------------------ | ------------------------------------------------------------------------------------ |
| `list-databases`           | `database.read`          | Databases assigned to the server.                                                    |
| `create-database`          | `database.create`        | Create a database and return its credentials.                                        |
| `rotate-database-password` | `database.update`        | Generate a new password.                                                             |
| `delete-database`          | `database.delete`        | Delete a database.                                                                   |
| `get-database-credentials` | `database.view_password` | Read the connection details.                                                         |
| `rename-server`            | `settings.rename`        | Change the server name and description.                                              |
| `reinstall-server`         | `settings.reinstall`     | Reinstall from the egg.                                                              |
| `set-docker-image`         | `startup.docker-image`   | Change the Docker image.                                                             |
| `set-egg`                  | `startup.software`       | Switch the server egg. Destructive scope; no-op when the egg and nest are unchanged. |
| `update-startup-variable`  | `startup.update`         | Change an egg variable.                                                              |
| `update-startup-command`   | `startup.command`        | Change the startup command (1-10000 characters).                                     |

### Schedules

| Tool                   | Permission        | Description                          |
| ---------------------- | ----------------- | ------------------------------------ |
| `list-schedules`       | `schedule.read`   | Schedules and their tasks.           |
| `create-schedule`      | `schedule.create` | Create a cron schedule.              |
| `update-schedule`      | `schedule.update` | Change cron data or status.          |
| `delete-schedule`      | `schedule.delete` | Delete a schedule.                   |
| `run-schedule`         | `schedule.update` | Trigger a schedule now.              |
| `create-schedule-task` | `schedule.update` | Add a command, power or backup task. |
| `update-schedule-task` | `schedule.update` | Change a task.                       |
| `delete-schedule-task` | `schedule.update` | Remove a task.                       |

Task creation additionally requires the permission for the action itself (for example `control.console` for a command task).

### Backups

| Tool                 | Permission        | Description                       |
| -------------------- | ----------------- | --------------------------------- |
| `list-backups`       | `backup.read`     | Backups stored for the server.    |
| `create-backup`      | `backup.create`   | Start a backup.                   |
| `delete-backup`      | `backup.delete`   | Delete a backup.                  |
| `restore-backup`     | `backup.restore`  | Restore the server from a backup. |
| `download-backup`    | `backup.download` | Signed backup download URL.       |
| `toggle-backup-lock` | `backup.delete`   | Lock or unlock a backup.          |

`create-backup` with `is_locked: true` only creates a locked backup when the account has `backup.delete`; otherwise the backup is created unlocked, matching the panel.

Wings and Calagopus backups run through the panel services; Elytra backups are submitted as daemon jobs. `restore-backup` applies the same idle-server and completed-backup checks to local and Elytra servers, and local restores keep the status update, daemon call and activity entry in one transaction.

Elytra jobs can be inspected and cancelled with `list-elytra-jobs`, `get-elytra-job` and `cancel-elytra-job`. They are only available on servers whose node uses the Elytra daemon. Listing jobs requires `backup.read` for the backup job types, and the server must be available.

### Asynchronous operations

Some tools return before the work has finished. They may return `accepted`, a job, or a server in a transient state; poll the matching read tool:

- `create-backup` and `restore-backup`: check `list-backups`, `get-server`, or `get-elytra-job` on Elytra.
- `reinstall-server`, `transfer-server` and `create-server`: check `get-server-context`, `get-server-resources` or `list-admin-servers`.
- `run-schedule`: check `list-schedules` (`last_run_at`) or `get-server-activity`.
- `send-power-action`: the daemon accepts the signal; check `get-server-resources`.

### Administration

These tools require a root administrator account and the `admin` MCP scope.

| Tool                       | Description                                                                                                       |
| -------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| `list-users`               | Search users.                                                                                                     |
| `get-user`                 | Read a user by ID, UUID or email.                                                                                 |
| `create-user`              | Create an account.                                                                                                |
| `update-user`              | Change account details or root admin access.                                                                      |
| `delete-user`              | Delete an account (not your own).                                                                                 |
| `list-nodes`               | Search nodes.                                                                                                     |
| `get-node`                 | Read a node.                                                                                                      |
| `create-node`              | Create a node.                                                                                                    |
| `update-node`              | Change a node.                                                                                                    |
| `reset-node-token`         | Regenerate the daemon token for a node (destructive).                                                             |
| `delete-node`              | Delete a node without servers.                                                                                    |
| `list-locations`           | List locations.                                                                                                   |
| `create-location`          | Create a location.                                                                                                |
| `update-location`          | Change a location and its region.                                                                                 |
| `delete-location`          | Delete a location without nodes.                                                                                  |
| `list-node-allocations`    | List a node's allocations.                                                                                        |
| `create-node-allocations`  | Create allocations on a node.                                                                                     |
| `update-node-allocation`   | Change an allocation alias.                                                                                       |
| `delete-node-allocation`   | Delete an unassigned allocation.                                                                                  |
| `list-database-hosts`      | List database hosts.                                                                                              |
| `get-database-host`        | Read a database host.                                                                                             |
| `create-database-host`     | Create a database host.                                                                                           |
| `update-database-host`     | Change a database host.                                                                                           |
| `delete-database-host`     | Delete a database host without databases.                                                                         |
| `list-mounts`              | List mounts.                                                                                                      |
| `get-mount`                | Read a mount with its eggs and nodes.                                                                             |
| `create-mount`             | Create a mount.                                                                                                   |
| `update-mount`             | Change a mount.                                                                                                   |
| `delete-mount`             | Delete a mount that is not assigned to any server.                                                                |
| `update-mount-targets`     | Attach or detach eggs and nodes from a mount.                                                                     |
| `list-nests`               | List nests with their details.                                                                                    |
| `create-nest`              | Create a nest.                                                                                                    |
| `update-nest`              | Rename a nest.                                                                                                    |
| `delete-nest`              | Delete an empty nest without eggs.                                                                                |
| `list-eggs`                | Search eggs.                                                                                                      |
| `get-egg`                  | Read an egg and its variables.                                                                                    |
| `create-egg`               | Create an egg.                                                                                                    |
| `update-egg`               | Change an egg.                                                                                                    |
| `delete-egg`               | Delete an egg without servers, child eggs or script dependents.                                                   |
| `create-egg-variable`      | Create an egg variable.                                                                                           |
| `update-egg-variable`      | Change an egg variable.                                                                                           |
| `delete-egg-variable`      | Delete an egg variable.                                                                                           |
| `list-admin-servers`       | Search every server on the panel.                                                                                 |
| `create-server`            | Create a server (requires a reachable daemon).                                                                    |
| `update-server-build`      | Change resources, limits and allocations.                                                                         |
| `update-server-details`    | Change owner, name, description or external ID.                                                                   |
| `set-server-suspension`    | Suspend or unsuspend a server.                                                                                    |
| `transfer-server`          | Transfer a server to another node.                                                                                |
| `delete-server`            | Delete any server.                                                                                                |
| `get-settings`             | Read general, advanced, mcp, mail, captcha and passkey settings.                                                  |
| `update-settings`          | Update one settings group. Secrets are write-only. Captcha and passkey values use the panel's form normalization. |
| `get-branding`             | Read the brand color and current logo.                                                                            |
| `update-branding`          | Set the brand color or logo (HTTP(S) URL or base64 upload), remove it, or rewind to a previous logo.              |
| `get-custom-navigation`    | Read the custom navigation items.                                                                                 |
| `update-custom-navigation` | Replace the custom navigation items (up to 3). `items` is required; send `[]` to clear.                           |

## Resources

| URI                              | Description                                   |
| -------------------------------- | --------------------------------------------- |
| `hydrodactyl://servers`          | Every server the account can access, as JSON. |
| `hydrodactyl://servers/{server}` | A single server addressed by UUID, as JSON.   |

Resources are read-only, require the `read` scope and respect the same ownership and subuser rules as the tools.

## Prompts

| Prompt                | Arguments                      | Description                                                    |
| --------------------- | ------------------------------ | -------------------------------------------------------------- |
| `troubleshoot-server` | `server`, `issue`              | Guided investigation of a server problem using the read tools. |
| `audit-server`        | `server`, `focus`              | Review backups, schedules, permissions and resource risks.     |
| `restore-backup`      | `server`, `backup`, `truncate` | Guide a safe backup restore with a dry-run and confirmation.   |
| `tune-schedule`       | `server`, `schedule`           | Review a schedule, its cron expression and its tasks.          |
| `edit-schedule-task`  | `server`, `schedule`, `task`   | Review or change one task inside a schedule.                   |
| `inspect-database`    | `server`, `database`           | Inspect a database's host, limits and connection details.      |
| `manage-allocation`   | `server`, `allocation`         | Review an allocation and its network configuration.            |

Prompts require the `read` scope and the matching server read permission for their resource (`backup.read`, `schedule.read`, `database.read` or `allocation.read`). Prompt arguments for servers, backups, schedules, tasks, allocations, databases, users and nodes are completed from the account's accessible resources; completions require the `read` scope, enforce those same resource permissions, and only offer users/nodes to root administrators with the `admin` scope. Tool argument completion is not part of MCP `2026-07-28`; the protocol only supports prompt and resource argument completion.

## Conformance

The protocol behavior targets the [`@modelcontextprotocol/conformance`](https://github.com/modelcontextprotocol/conformance) suite for revision `2026-07-28` and was checked against it during development; the conformance harness itself is not bundled or run in this repository's CI. The scenarios covering stateless discovery, caching hints, HTTP headers, DNS rebinding protection, tools/resources/prompts listings and resource-not-found errors were exercised. Scenarios that call the suite's own diagnostic fixture tools (`test_missing_capability`, `test_streaming_elicitation`, `test_logging_tool`, `json_schema_2020_12_tool`) are not applicable to a production server that does not expose those fixtures.

## Best practices

- **Stateless HTTP.** The endpoint is Streamable HTTP without protocol sessions, session IDs or connection-bound state.
- **Authentication and least privilege.** Account API keys inherit the panel's 2FA, IP allowlist, revocation and scopes. Server permissions are checked per tool; panel-wide tools require root administration and the `admin` scope.
- **Input validation.** Every catalog tool is validated against its `inputSchema` before execution, including required fields, types, enums, ranges and unknown arguments. Input schemas and closed nested objects declare `additionalProperties: false`; intentionally open key/value maps such as `environment` are the documented exception.
- **Actionable failures.** Validation and business-rule failures return `isError: true` results that name the invalid field and the valid values. Unknown tools called directly remain JSON-RPC protocol errors.
- **Tool definitions.** Names follow one kebab-case style, descriptions say what each tool does, read-only tools carry `readOnlyHint`, destructive tools carry `destructiveHint`, and `search_tools` returns the title, input schema, output schema and annotations.
- **Structured output.** Tools that declare `outputSchema` return matching `structuredContent` and also serialize the JSON in a text block for older clients.
- **Bounded results.** List tools paginate or cap their results, and file reads use the panel's edit-size limit.
- **Safe retries.** Write tools accept `idempotency_key`; the main destructive tools accept `dry_run` for a preview.
- **Auditability.** Server actions are written to the panel activity log, linked to the server so they appear in its activity page and trigger its webhooks, including the API key used. Admin mutations through MCP are recorded as `admin:mcp.*` account activity entries with redacted arguments. Entries created through `/mcp` are marked `is_mcp` and shown with the MCP badge in the activity UI, distinguishing them from regular API key usage. The server activity tools apply the panel's hidden-admin filter and mask other actors' IP properties.

**Known deviation:** the MCP guidance recommends OAuth 2.1 for a shared remote server. Hydrodactyl currently uses account API keys as an interim while the OAuth flow is designed; the key is scoped, revocable, 2FA-protected and IP-restricted, but it is not a full OAuth resource server.

## Security notes

- MCP authorization is optional. The 2026-07-28 architecture explicitly supports bearer tokens, API keys and custom headers; OAuth is recommended but not required. Hydrodactyl uses the panel's account API keys so MCP access inherits the panel's permissions, 2FA, IP allowlist and revocation.
- Account API keys only. Application API keys and session-authenticated requests are rejected.
- The panel's 2FA requirement, API key IP allowlist and client API rate limit apply to `/mcp`.
- **MCP scopes only apply to `/mcp`.** Enabling MCP marks the key as **MCP only** automatically, making it unusable on the client and Application APIs; otherwise the same account API key remains valid there with the account's normal permissions. Keep the key out of source control, restrict it with an IP allowlist when possible, and revoke it when no longer needed.
- **`admin` is powerful.** Tools such as `update-settings` can change panel security settings (2FA, captcha, passkeys and mail). Grant `admin` only to agents you trust, and confirm settings changes explicitly.
- **Tool output is untrusted.** File contents, logs, server metadata and activity entries can contain prompt-injection text. Use least-privilege keys, avoid destructive scopes on inspection agents, and confirm destructive actions.
- Server actions are recorded in the activity log.
- `read-file` and `get-server-logs` never bypass file permissions and truncate large content.
- Admin tools never return secrets: mail passwords and captcha secret keys are reported as set or unset.
- To revoke access, delete the API key or disable **MCP Server** in the admin settings.

## Limitations

- `get-server-console` returns the WebSocket URL and a short-lived, view-only token; the MCP client must be able to open a WebSocket to consume the live stream. Sending commands requires the separate destructive `send-console-command` tool and its `control.console` permission. Otherwise, read log files.
- `get-server-tps` parses TPS lines from the newest log. TPS, player counts and similar game-specific values depend on the egg and what the server writes to its console or logs.
- `create-server` needs a reachable daemon to install the server; offline nodes return a daemon error.

## Troubleshooting

| Symptom         | Likely cause                                                                                            |
| --------------- | ------------------------------------------------------------------------------------------------------- |
| `404` on `/mcp` | The endpoint is disabled in the admin settings.                                                         |
| `401`           | Missing or invalid Bearer token.                                                                        |
| `403`           | The token is an application API key, or the account lacks the required server permission.               |
| `400` header    | A modern client sent a missing or mismatched `MCP-Protocol-Version`, `Mcp-Method` or `Mcp-Name` header. |
| `scope` error   | The API key has MCP scopes that do not cover the requested tool.                                        |
| Daemon errors   | The node is offline or the server is in a state that does not allow the action.                         |
