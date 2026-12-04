<?php

namespace Pterodactyl\Tests\Integration\Mcp;

use Mockery;
use Pterodactyl\Models\User;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Permission;
use Pterodactyl\Mcp\Tools\CopyFileTool;
use Pterodactyl\Mcp\Tools\ReadFileTool;
use Pterodactyl\Mcp\Tools\ListFilesTool;
use Pterodactyl\Mcp\Tools\ChmodFilesTool;
use Pterodactyl\Mcp\Tools\CompressFilesTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\DecompressFileTool;
use Pterodactyl\Mcp\Servers\HydrodactylServer;
use Pterodactyl\Mcp\Tools\GetFileUploadUrlTool;
use Pterodactyl\Mcp\Tools\GetFileDownloadUrlTool;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class FileToolsTest extends ClientApiIntegrationTestCase
{
    protected function tearDown(): void
    {
        ApiKey::query()->forceDelete();

        parent::tearDown();
    }

    private function mockRepository(): Mockery\MockInterface
    {
        $repository = \Mockery::mock(DaemonFileRepository::class);
        $this->app->instance(DaemonFileRepository::class, $repository);
        $repository->shouldReceive('setServer')->andReturnSelf();

        return $repository;
    }

    public function testDirectoryListingIsPaginated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = $this->mockRepository();
        $repository->shouldReceive('getDirectory')->once()->with('/')->andReturn([
            ['name' => 'a.txt', 'file' => true, 'size' => 1],
            ['name' => 'b.txt', 'file' => true, 'size' => 2],
            ['name' => 'c.txt', 'file' => true, 'size' => 3],
        ]);

        $response = HydrodactylServer::actingAs($user)->tool(ListFilesTool::class, [
            'server' => $server->uuid,
            'directory' => '/',
            'limit' => 2,
            'offset' => 1,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('total', 3)
                ->where('limit', 2)
                ->where('offset', 1)
                ->where('has_more', false)
                ->has('files', 2, fn (AssertableJson $json) => $json
                    ->where('name', 'b.txt')
                    ->etc())
                ->etc();
        });
    }

    public function testFileCanBeCopied(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = $this->mockRepository();
        $repository->shouldReceive('copyFile')->once()->with('/server.properties');

        $response = HydrodactylServer::actingAs($user)->tool(CopyFileTool::class, [
            'server' => $server->uuid,
            'location' => '/server.properties',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('location', '/server.properties')
                ->where('status', 'copied')
                ->etc();
        });
    }

    public function testFilesCanBeCompressed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = $this->mockRepository();
        $repository->shouldReceive('compressFiles')->once()->with('/', ['a.txt'])->andReturn([
            'name' => 'a.tar.gz',
            'file' => true,
            'size' => 10,
            'mime' => 'application/gzip',
        ]);

        $response = HydrodactylServer::actingAs($user)->tool(CompressFilesTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'files' => ['a.txt'],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('file.name', 'a.tar.gz')
                ->where('file.size', 10)
                ->etc();
        });
    }

    public function testArchiveCanBeDecompressed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = $this->mockRepository();
        $repository->shouldReceive('decompressFile')->once()->with('/', 'a.tar.gz');

        $response = HydrodactylServer::actingAs($user)->tool(DecompressFileTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'file' => 'a.tar.gz',
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('file', 'a.tar.gz')
                ->where('status', 'decompressed')
                ->etc();
        });
    }

    public function testFilePermissionsCanBeChanged(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = $this->mockRepository();
        $repository->shouldReceive('chmodFiles')
            ->once()
            ->with('/', [['file' => 'a.txt', 'mode' => '644']]);

        $response = HydrodactylServer::actingAs($user)->tool(ChmodFilesTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'files' => [['file' => 'a.txt', 'mode' => '644']],
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('status', 'changed')
                ->etc();
        });
    }

    public function testSignedDownloadAndUploadUrlsCanBeGenerated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $download = HydrodactylServer::actingAs($user)->tool(GetFileDownloadUrlTool::class, [
            'server' => $server->uuid,
            'file' => '/server.properties',
        ]);

        $download->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('file', '/server.properties')
                ->has('url')
                ->etc();
        });

        $download->assertSee('/download/file?token=');

        $upload = HydrodactylServer::actingAs($user)->tool(GetFileUploadUrlTool::class, [
            'server' => $server->uuid,
        ]);

        $upload->assertOk()->assertSee('/upload/file?token=');
    }

    public function testSubuserWithoutFileCreatePermissionCannotUpload(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = HydrodactylServer::actingAs($user)->tool(GetFileUploadUrlTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['file.create']);
    }

    public function testFileArgumentsAreValidated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        HydrodactylServer::actingAs($user)->tool(ReadFileTool::class, [
            'server' => $server->uuid,
        ])->assertHasErrors(['file']);

        HydrodactylServer::actingAs($user)->tool(ChmodFilesTool::class, [
            'server' => $server->uuid,
            'files' => [['file' => 'server.properties', 'mode' => '999']],
        ])->assertHasErrors(['mode']);
    }
}
