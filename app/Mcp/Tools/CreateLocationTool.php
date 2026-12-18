<?php

namespace Pterodactyl\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Pterodactyl\Models\Location;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Mcp\Support\ServerAccess;
use Pterodactyl\Mcp\Support\AdminPresenter;
use Laravel\Mcp\Server\Attributes\Description;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Pterodactyl\Services\Locations\LocationCreationService;

#[Description('Create a location. Requires a root administrator.')]
class CreateLocationTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private LocationCreationService $locations,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);

        $data = [
            'short' => $request->get('short'),
            'long' => $request->get('long'),
            'region_flag' => $request->get('region_flag'),
            'region_name' => $request->get('region_name'),
        ];

        $validated = Validator::make($data, Location::getRules())->validate();

        /** @var Location $location */
        $location = $this->locations->handle($validated);

        return Response::structured([
            'location' => AdminPresenter::location($location),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'short' => $schema->string()->description('Short location identifier.')->required(),
            'long' => $schema->string()->description('Long location name.')->nullable(),
            'region_flag' => $schema->string()->description('Two-letter ISO 3166-1 region code.')->nullable(),
            'region_name' => $schema->string()->description('Region display name.')->nullable(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
