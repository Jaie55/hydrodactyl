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
use Pterodactyl\Mcp\Tools\DeleteFilesTool;
use Pterodactyl\Mcp\Tools\CompressFilesTool;
use Illuminate\Testing\Fluent\AssertableJson;
use Pterodactyl\Mcp\Tools\DecompressFileTool;
use Pterodactyl\Mcp\Tools\GetFileUploadUrlTool;
use Pterodactyl\Mcp\Tools\GetFileDownloadUrlTool;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

class FileToolsTest extends McpTestCase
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

        $response = $this->callMcpTool($user, ListFilesTool::class, [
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

        $response = $this->callMcpTool($user, CopyFileTool::class, [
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

        $response = $this->callMcpTool($user, CompressFilesTool::class, [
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

        $response = $this->callMcpTool($user, DecompressFileTool::class, [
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

        $response = $this->callMcpTool($user, ChmodFilesTool::class, [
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

        $download = $this->callMcpTool($user, GetFileDownloadUrlTool::class, [
            'server' => $server->uuid,
            'file' => '/server.properties',
        ]);

        $download->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('file', '/server.properties')
                ->has('url')
                ->etc();
        });

        $download->assertSee('/download/file?token=');

        $upload = $this->callMcpTool($user, GetFileUploadUrlTool::class, [
            'server' => $server->uuid,
        ]);

        $upload->assertOk()->assertSee('/upload/file?token=');
    }

    public function testSubuserWithoutFileCreatePermissionCannotUpload(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, GetFileUploadUrlTool::class, [
            'server' => $server->uuid,
        ]);

        $response->assertHasErrors(['file.create']);
    }

    public function testDownloadUrlRequiresReadContentPermission(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_READ]);

        $response = $this->callMcpTool($user, GetFileDownloadUrlTool::class, [
            'server' => $server->uuid,
            'file' => '/server.properties',
        ]);

        $response->assertHasErrors(['file.read-content']);
    }

    public function testSignedUploadUrlIsNotCachedByIdempotencyKey(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $first = $this->callMcpTool($user, GetFileUploadUrlTool::class, [
            'server' => $server->uuid,
            'idempotency_key' => 'upload-url-once',
        ]);

        $second = $this->callMcpTool($user, GetFileUploadUrlTool::class, [
            'server' => $server->uuid,
            'idempotency_key' => 'upload-url-once',
        ]);

        $first->assertOk();
        $second->assertOk();

        $ref = new \ReflectionProperty($first, 'response');
        $ref->setAccessible(true);
        $firstData = $ref->getValue($first)->toArray();
        $secondData = $ref->getValue($second)->toArray();

        $firstUrl = $firstData['result']['structuredContent']['url'] ?? ($firstData['result']['content'][0]['text'] ?? '');
        $secondUrl = $secondData['result']['structuredContent']['url'] ?? ($secondData['result']['content'][0]['text'] ?? '');

        $this->assertNotSame($firstUrl, $secondUrl);
    }

    public function testFileDeletionCanBePreviewedWithoutCallingTheDaemon(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $repository = $this->mockRepository();
        $repository->shouldNotReceive('deleteFiles');

        $response = $this->callMcpTool($user, DeleteFilesTool::class, [
            'server' => $server->uuid,
            'root' => '/',
            'files' => ['server.properties'],
            'dry_run' => true,
        ]);

        $response->assertOk()->assertStructuredContent(function (AssertableJson $json) {
            $json->where('dry_run', true)
                ->where('files.0', 'server.properties')
                ->where('status', 'would_delete')
                ->etc();
        });
    }

    public function testFileArgumentsAreValidated(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['owner_id' => $user->id]);

        $this->callMcpTool($user, ReadFileTool::class, [
            'server' => $server->uuid,
        ])->assertHasErrors(['file']);

        $this->callMcpTool($user, ChmodFilesTool::class, [
            'server' => $server->uuid,
            'files' => [['file' => 'server.properties', 'mode' => '999']],
        ])->assertHasErrors(['mode']);
    }
}
