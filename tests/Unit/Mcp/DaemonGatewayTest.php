<?php

namespace Pterodactyl\Tests\Unit\Mcp;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Mcp\Support\DaemonGateway;

class DaemonGatewayTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('daemonTypeProvider')]
    public function testItResolvesRepositoriesForTheNodeDaemonType(string $daemonType, string $namespace): void
    {
        $node = new Node(['daemonType' => $daemonType]);
        $server = new Server();
        $server->setRelation('node', $node);

        $gateway = $this->app->make(DaemonGateway::class);

        $repositories = [
            'server' => 'DaemonServerRepository',
            'files' => 'DaemonFileRepository',
            'power' => 'DaemonPowerRepository',
            'command' => 'DaemonCommandRepository',
        ];

        foreach ($repositories as $method => $repository) {
            $class = $namespace . '\\' . $repository;

            $mock = \Mockery::mock($class);
            $this->app->instance($class, $mock);

            $this->assertSame($mock, $gateway->{$method}($server));
        }
    }

    public static function daemonTypeProvider(): array
    {
        return [
            'wings' => ['wings', 'Pterodactyl\\Repositories\\Wings'],
            'elytra' => ['elytra', 'Pterodactyl\\Repositories\\Elytra'],
            'calagopus' => ['calagopus', 'Pterodactyl\\Repositories\\Calagopus'],
            'fallback' => ['unknown', 'Pterodactyl\\Repositories\\Wings'],
        ];
    }

    protected function tearDown(): void
    {
        \Mockery::close();

        parent::tearDown();
    }
}
