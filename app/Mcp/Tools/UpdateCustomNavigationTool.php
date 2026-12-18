<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;
use Pterodactyl\Http\Requests\Admin\Settings\CustomNavigationSettingsFormRequest;

#[Description('Update the custom navigation items (up to 3). Requires a root administrator.')]
class UpdateCustomNavigationTool extends AdminTool
{
    private const ICONS = [
        'link', 'book', 'globe', 'help', 'home', 'store', 'discord', 'document', 'terminal', 'rocket',
    ];

    public function __construct(
        ServerAccess $access,
        private SettingsRepositoryInterface $settings,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $items = (array) $request->get('items', []);
        $items = array_slice(array_values(array_filter($items, 'is_array')), 0, 3);

        $rules = (new CustomNavigationSettingsFormRequest())->rules();
        $validated = Validator::make(['app:custom_nav_items' => $items], $rules)->validate();

        $normalized = collect($validated['app:custom_nav_items'] ?? [])
            ->take(3)
            ->map(function (array $item): ?array {
                $label = trim((string) ($item['label'] ?? ''));
                $url = trim((string) ($item['url'] ?? ''));
                $icon = trim((string) ($item['icon'] ?? 'link'));

                if ($label === '' && $url === '') {
                    return null;
                }

                return [
                    'label' => $label,
                    'url' => $url,
                    'icon' => $icon !== '' ? $icon : 'link',
                ];
            })
            ->filter()
            ->values()
            ->all();

        $this->settings->set('settings::app:custom_nav_items', json_encode($normalized));

        return Response::structured([
            'items' => $normalized,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'items' => $schema->array()
                ->description('Navigation items. Send an empty array to clear them.')
                ->items($schema->object([
                    'label' => $schema->string()->description('Display label (max 32).'),
                    'url' => $schema->string()->description('Internal path or HTTP(S) URL.'),
                    'icon' => $schema->string()->description('Icon name.')->enum(self::ICONS),
                ])->withoutAdditionalProperties())
                ->max(3)
                ->required(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
