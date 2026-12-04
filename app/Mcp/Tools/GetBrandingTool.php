<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Services\Admin\LogoService;
use Laravel\Mcp\Server\Attributes\Description;
use Pterodactyl\Mcp\Support\BrandingPresenter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read the panel logo and brand color. Requires a root administrator.')]
#[IsReadOnly]
class GetBrandingTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private LogoService $logo,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        return Response::structured([
            'branding' => BrandingPresenter::present($this->logo),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
