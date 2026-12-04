<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Services\Admin\LogoService;
use Pterodactyl\Exceptions\DisplayException;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\BrandingPresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

#[Description('Update the panel logo or brand color. Requires a root administrator.')]
class UpdateBrandingTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private LogoService $logo,
        private SettingsRepositoryInterface $settings,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $missing = new \stdClass();
        $brandColor = $request->get('brand_color', $missing);
        $logoUrl = $request->get('logo_url', $missing);
        $removeLogo = (bool) $request->get('remove_logo', false);
        $rewind = $request->get('rewind', $missing);

        Validator::make([
            'brand_color' => $brandColor === $missing ? null : $brandColor,
            'logo_url' => $logoUrl === $missing ? null : $logoUrl,
            'remove_logo' => $removeLogo,
            'rewind' => $rewind === $missing ? null : $rewind,
        ], [
            'brand_color' => ['nullable', 'string', 'max:7', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'logo_url' => ['nullable', 'url', 'max:2048'],
            'remove_logo' => ['boolean'],
            'rewind' => ['nullable', 'integer', 'min:0'],
        ])->validate();

        try {
            if ($brandColor !== $missing) {
                if (is_null($brandColor)) {
                    $this->settings->forget('settings::app:brand_color');
                } else {
                    $this->settings->set('settings::app:brand_color', $brandColor);
                }

                config([
                    'app.brand_color' => $this->settings->get(
                        'settings::app:brand_color',
                        config('app.brand_color_default'),
                    ),
                ]);
            }

            $data = [];
            if ($removeLogo) {
                $data['remove'] = true;
            } elseif ($rewind !== $missing) {
                $data['rewind'] = (int) $rewind;
            } elseif ($logoUrl !== $missing && !empty($logoUrl)) {
                $data['logo_url'] = $logoUrl;
            }

            $this->logo->handle($data);
        } catch (\Throwable $exception) {
            throw new DisplayException(__('exceptions.admin.logo_update_failed'), $exception);
        }

        return Response::structured([
            'branding' => BrandingPresenter::present($this->logo),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'brand_color' => $schema->string()->description('Brand color as #RGB or #RRGGBB. Send null to reset.')->nullable(),
            'logo_url' => $schema->string()->description('HTTP(S) URL for the logo.'),
            'remove_logo' => $schema->boolean()->description('Remove the current logo.')->default(false),
            'rewind' => $schema->integer()->description('Restore a logo from history by index.'),
        ];
    }
}
