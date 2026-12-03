# MCP Server

Hydrodactyl ships an optional [Model Context Protocol](https://modelcontextprotocol.io) endpoint that lets AI assistants inspect and manage game servers through the panel.

The endpoint is **client-scoped**: an assistant acts with the account API key it connects with and can only reach servers that account owns or is a subuser of, with the same permissions the panel enforces everywhere else. Root administrators can use the same tools on any server.

The feature is **disabled by default** and must be enabled from the admin settings.

## Enabling the endpoint

1. Open **Admin → Settings → Advanced**.
2. Under **MCP Server**, set the status to **Enabled** and save.
3. Create an account API key in **Account → API Keys**. The key is shown once; copy the full value.

The endpoint is available at:

```
https://your-panel.example.com/mcp
```

When the feature is disabled the route returns `404`, even for authenticated requests.

## Connecting a client

MCP clients authenticate with the account API key as a Bearer token:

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

## Tools

Read-only tools:

| Tool                   | Permission          | Description                                                             |
| ---------------------- | ------------------- | ----------------------------------------------------------------------- |
| `list-servers`         | —                   | Servers the account can access. Root admins can pass `all: true`.       |
| `get-server`           | —                   | Configuration, limits, node/egg, allocations and effective permissions. |
| `get-server-resources` | —                   | Live state, CPU, memory, disk, network and uptime from the daemon.      |
| `get-server-startup`   | `startup.read`      | Startup command, Docker images and editable variables.                  |
| `list-files`           | `file.read`         | Directory listing.                                                      |
| `read-file`            | `file.read-content` | Text file contents, truncated to `max_bytes`.                           |
| `get-server-logs`      | `file.read-content` | Tail of the newest file in `/logs`, or an explicit path.                |

Write tools:

| Tool                   | Permission                                           | Description                              |
| ---------------------- | ---------------------------------------------------- | ---------------------------------------- |
| `send-power-action`    | `control.start`, `control.stop` or `control.restart` | Start, stop, restart or kill a server.   |
| `send-console-command` | `control.console`                                    | Send a command to the server console.    |
| `write-file`           | `file.create`                                        | Create or overwrite a file.              |
| `create-directory`     | `file.create`                                        | Create a directory.                      |
| `rename-file`          | `file.update`                                        | Rename or move a file.                   |
| `delete-files`         | `file.delete`                                        | Delete one or more files or directories. |

Write tools are marked as destructive in their MCP annotations.

## Security notes

- Account API keys only. Application API keys and session-authenticated requests are rejected.
- The panel's 2FA requirement, API key IP allowlist and client API rate limit apply to `/mcp`.
- Server actions are recorded in the activity log.
- `read-file` and `get-server-logs` never bypass file permissions and truncate large content.
- To revoke access, delete the API key or disable **MCP Server** in the admin settings.

## Limitations

- Console output is read from log files (for example `/logs/latest.log`), not from a live WebSocket stream. To capture a command's output, send the command and read the log afterwards.
- TPS, player counts and similar game-specific values depend on the egg and what the server writes to its console or logs.

## Troubleshooting

| Symptom         | Likely cause                                                                              |
| --------------- | ----------------------------------------------------------------------------------------- |
| `404` on `/mcp` | The endpoint is disabled in the admin settings.                                           |
| `401`           | Missing or invalid Bearer token.                                                          |
| `403`           | The token is an application API key, or the account lacks the required server permission. |
| Daemon errors   | The node is offline or the server is in a state that does not allow the action.           |
