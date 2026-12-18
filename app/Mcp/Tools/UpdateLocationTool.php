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
use Pterodactyl\Services\Locations\LocationUpdateService;

#[Description('Update a location. Requires a root administrator.')]
class UpdateLocationTool extends AdminTool
{
    public function __construct(
        ServerAccess $access,
        private LocationUpdateService $locations,
    ) {
        parent::__construct($access);
    }

    protected function execute(Request $request): Response|ResponseFactory
    {
        $this->admin($request);
        $location = $this->findLocation($request->get('location'));

        $missing = new \stdClass();
        $data = [];

        foreach (['short', 'long', 'region_flag', 'region_name'] as $field) {
            $value = $request->get($field, $missing);
            if ($value !== $missing) {
                $data[$field] = $value;
            }
        }

        $rules = collect(Location::getRulesForUpdate($location))->only(array_keys($data))->all();
        $validated = Validator::make($data, $rules)->validate();

        /** @var Location $location */
        $location = $this->locations->handle($location, $validated);

        return Response::structured([
            'location' => AdminPresenter::location($location),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'location' => $schema->union(['string', 'integer'])->description('Location ID or short code.')->required(),
            'short' => $schema->string()->description('Short location identifier.'),
            'long' => $schema->string()->description('Long location name.')->nullable(),
            'region_flag' => $schema->string()->description('Two-letter ISO 3166-1 region code.')->nullable(),
            'region_name' => $schema->string()->description('Region display name.')->nullable(),
            'idempotency_key' => $schema->string()
                ->description('Optional unique key that makes retries safe.')
                ->max(255),
        ];
    }
}
