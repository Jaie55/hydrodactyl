<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

#[Description('Read the custom navigation items. Requires a root administrator.')]
#[IsReadOnly]
class GetCustomNavigationTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private ConfigRepository $config,
        private SettingsRepositoryInterface $settings,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $raw = $this->settings->get(
            'settings::app:custom_nav_items',
            $this->config->get('app.custom_nav_items', '[]'),
        );

        $items = is_array($raw) ? $raw : json_decode((string) $raw, true);

        return Response::structured([
            'items' => is_array($items) ? array_slice($items, 0, 3) : [],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
