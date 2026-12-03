<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\DaemonGateway;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read the latest TPS values from a Minecraft server log, when present.')]
#[IsReadOnly]
class GetServerTpsTool extends ServerTool
{
    public function __construct(ServerAccess $access, private DaemonGateway $daemon)
    {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $server = $this->server($request, Permission::ACTION_FILE_READ_CONTENT, true);

        $maxBytes = 64 * 1024;
        $path = $request->get('path');

        if (is_null($path)) {
            $contents = $this->daemon->files($server)->setServer($server)->getDirectory('/logs');
            $entry = collect($contents)
                ->filter(fn (array $file) => ($file['file'] ?? true) === true)
                ->sortByDesc(fn (array $file) => $file['modified'] ?? '')
                ->first();

            if (is_null($entry)) {
                return Response::structured([
                    'uuid' => $server->uuid,
                    'path' => null,
                    'tps' => null,
                    'hint' => __('exceptions.mcp.logs_missing'),
                ]);
            }

            $path = '/logs/' . $entry['name'];
        }

        $content = $this->daemon->files($server)->setServer($server)->getContent((string) $path, (int) config('pterodactyl.files.max_edit_size'));

        if (strlen($content) > $maxBytes) {
            $content = mb_strcut($content, max(0, strlen($content) - $maxBytes), $maxBytes, 'UTF-8');
        }

        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $sample = null;
        $tps = null;

        foreach ($lines as $line) {
            if (preg_match('/TPS from last 1m, 5m, 15m:\s*([\d.]+),\s*([\d.]+),\s*([\d.]+)/i', $line, $matches)) {
                $sample = trim($line);
                $tps = [
                    '1m' => (float) $matches[1],
                    '5m' => (float) $matches[2],
                    '15m' => (float) $matches[3],
                ];

                continue;
            }

            if (preg_match('/\bTPS\s*[:=]\s*([\d.]+)(?:\s*,\s*([\d.]+))?(?:\s*,\s*([\d.]+))?/i', $line, $matches)) {
                $sample = trim($line);
                $tps = [
                    '1m' => (float) $matches[1],
                    '5m' => isset($matches[2]) ? (float) $matches[2] : null,
                    '15m' => isset($matches[3]) ? (float) $matches[3] : null,
                ];
            }
        }

        return Response::structured([
            'uuid' => $server->uuid,
            'path' => $path,
            'tps' => $tps,
            'sample' => $sample,
            'hint' => is_null($tps)
                ? 'No TPS line was found in the scanned log. Run a TPS command such as /tps and try again.'
                : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'server' => $schema->string()
                ->description('The UUID of the server, as returned by list-servers.')
                ->required(),
            'path' => $schema->string()
                ->description('Absolute path to a log file. Defaults to the newest file in /logs.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'uuid' => $schema->string(),
            'path' => $schema->string()->nullable(),
            'tps' => $schema->object([
                '1m' => $schema->number(),
                '5m' => $schema->number()->nullable(),
                '15m' => $schema->number()->nullable(),
            ])->nullable(),
            'sample' => $schema->string()->nullable(),
            'hint' => $schema->string()->nullable(),
        ];
    }
}
