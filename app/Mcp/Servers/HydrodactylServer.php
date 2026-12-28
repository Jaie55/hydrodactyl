<?php

namespace Pterodactyl\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Enums\CacheScope;
use Laravel\Mcp\Server\ServerContext;
use Pterodactyl\Mcp\Tools\GetEggTool;
use Pterodactyl\Mcp\Tools\SetEggTool;
use Laravel\Mcp\Enums\ProtocolVersion;
use Laravel\Mcp\Schema\Implementation;
use Pterodactyl\Mcp\Tools\GetNodeTool;
use Pterodactyl\Mcp\Tools\GetUserTool;
use Laravel\Mcp\Server\Attributes\Name;
use Pterodactyl\Mcp\Tools\CopyFileTool;
use Pterodactyl\Mcp\Tools\GetMountTool;
use Pterodactyl\Mcp\Tools\ListEggsTool;
use Pterodactyl\Mcp\Tools\ReadFileTool;
use Pterodactyl\Mcp\Tools\CreateEggTool;
use Pterodactyl\Mcp\Tools\DeleteEggTool;
use Pterodactyl\Mcp\Tools\GetServerTool;
use Pterodactyl\Mcp\Tools\ListFilesTool;
use Pterodactyl\Mcp\Tools\ListNestsTool;
use Pterodactyl\Mcp\Tools\ListNodesTool;
use Pterodactyl\Mcp\Tools\ListUsersTool;
use Pterodactyl\Mcp\Tools\UpdateEggTool;
use Pterodactyl\Mcp\Tools\WriteFileTool;
use Pterodactyl\Mcp\Tools\ChmodFilesTool;
use Pterodactyl\Mcp\Tools\CreateNestTool;
use Pterodactyl\Mcp\Tools\CreateNodeTool;
use Pterodactyl\Mcp\Tools\CreateUserTool;
use Pterodactyl\Mcp\Tools\DeleteNestTool;
use Pterodactyl\Mcp\Tools\DeleteNodeTool;
use Pterodactyl\Mcp\Tools\DeleteUserTool;
use Pterodactyl\Mcp\Tools\GetAccountTool;
use Pterodactyl\Mcp\Tools\ListMountsTool;
use Pterodactyl\Mcp\Tools\RenameFileTool;
use Pterodactyl\Mcp\Tools\UpdateNestTool;
use Pterodactyl\Mcp\Tools\UpdateNodeTool;
use Pterodactyl\Mcp\Tools\UpdateUserTool;
use Laravel\Mcp\Server\Attributes\Version;
use Pterodactyl\Mcp\Tools\CreateMountTool;
use Pterodactyl\Mcp\Tools\DeleteFilesTool;
use Pterodactyl\Mcp\Tools\DeleteMountTool;
use Pterodactyl\Mcp\Tools\GetBrandingTool;
use Pterodactyl\Mcp\Tools\GetSettingsTool;
use Pterodactyl\Mcp\Tools\ListBackupsTool;
use Pterodactyl\Mcp\Tools\ListServersTool;
use Pterodactyl\Mcp\Tools\RunScheduleTool;
use Pterodactyl\Mcp\Tools\UpdateMountTool;
use Pterodactyl\Mcp\Tools\CreateBackupTool;
use Pterodactyl\Mcp\Tools\CreateServerTool;
use Pterodactyl\Mcp\Tools\DeleteBackupTool;
use Pterodactyl\Mcp\Tools\DeleteServerTool;
use Pterodactyl\Mcp\Tools\GetElytraJobTool;
use Pterodactyl\Mcp\Tools\GetServerTpsTool;
use Pterodactyl\Mcp\Tools\ListSubusersTool;
use Pterodactyl\Mcp\Tools\RenameServerTool;
use Laravel\Mcp\Server\Attributes\Cacheable;
use Pterodactyl\Mcp\Tools\CompressFilesTool;
use Pterodactyl\Mcp\Tools\CreateSubuserTool;
use Pterodactyl\Mcp\Tools\DeleteSubuserTool;
use Pterodactyl\Mcp\Tools\GetServerLogsTool;
use Pterodactyl\Mcp\Tools\ListDatabasesTool;
use Pterodactyl\Mcp\Tools\ListLocationsTool;
use Pterodactyl\Mcp\Tools\ListSchedulesTool;
use Pterodactyl\Mcp\Tools\RestoreBackupTool;
use Pterodactyl\Mcp\Tools\UpdateSubuserTool;
use Pterodactyl\Mcp\Resources\ServerResource;
use Pterodactyl\Mcp\Tools\CreateDatabaseTool;
use Pterodactyl\Mcp\Tools\CreateLocationTool;
use Pterodactyl\Mcp\Tools\CreateScheduleTool;
use Pterodactyl\Mcp\Tools\DecompressFileTool;
use Pterodactyl\Mcp\Tools\DeleteDatabaseTool;
use Pterodactyl\Mcp\Tools\DeleteLocationTool;
use Pterodactyl\Mcp\Tools\DeleteScheduleTool;
use Pterodactyl\Mcp\Tools\DownloadBackupTool;
use Pterodactyl\Mcp\Tools\ListElytraJobsTool;
use Pterodactyl\Mcp\Tools\ResetNodeTokenTool;
use Pterodactyl\Mcp\Tools\SetDockerImageTool;
use Pterodactyl\Mcp\Tools\TransferServerTool;
use Pterodactyl\Mcp\Tools\UpdateBrandingTool;
use Pterodactyl\Mcp\Tools\UpdateLocationTool;
use Pterodactyl\Mcp\Tools\UpdateScheduleTool;
use Pterodactyl\Mcp\Tools\UpdateSettingsTool;
use Pterodactyl\Mcp\Prompts\AuditServerPrompt;
use Pterodactyl\Mcp\Resources\ServersResource;
use Pterodactyl\Mcp\Tools\CancelElytraJobTool;
use Pterodactyl\Mcp\Tools\CreateDirectoryTool;
use Pterodactyl\Mcp\Tools\GetDatabaseHostTool;
use Pterodactyl\Mcp\Tools\ListAllocationsTool;
use Pterodactyl\Mcp\Tools\ReinstallServerTool;
use Pterodactyl\Mcp\Tools\SendPowerActionTool;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Transport\HttpTransport;
use Pterodactyl\Mcp\Prompts\TuneSchedulePrompt;
use Pterodactyl\Mcp\Tools\CreateAllocationTool;
use Pterodactyl\Mcp\Tools\DeleteAllocationTool;
use Pterodactyl\Mcp\Tools\GetFileUploadUrlTool;
use Pterodactyl\Mcp\Tools\GetServerConsoleTool;
use Pterodactyl\Mcp\Tools\GetServerContextTool;
use Pterodactyl\Mcp\Tools\GetServerStartupTool;
use Pterodactyl\Mcp\Tools\ListAdminServersTool;
use Pterodactyl\Mcp\Tools\ToggleBackupLockTool;
use Pterodactyl\Mcp\Tools\UpdateAllocationTool;
use Pterodactyl\Mcp\Prompts\RestoreBackupPrompt;
use Pterodactyl\Mcp\Tools\CreateEggVariableTool;
use Pterodactyl\Mcp\Tools\DeleteEggVariableTool;
use Pterodactyl\Mcp\Tools\GetServerActivityTool;
use Pterodactyl\Mcp\Tools\ListDatabaseHostsTool;
use Pterodactyl\Mcp\Tools\UpdateEggVariableTool;
use Pterodactyl\Mcp\Tools\UpdateServerBuildTool;
use Pterodactyl\Mcp\Tools\CreateDatabaseHostTool;
use Pterodactyl\Mcp\Tools\CreateScheduleTaskTool;
use Pterodactyl\Mcp\Tools\DeleteDatabaseHostTool;
use Pterodactyl\Mcp\Tools\DeleteScheduleTaskTool;
use Pterodactyl\Mcp\Tools\GetFileDownloadUrlTool;
use Pterodactyl\Mcp\Tools\GetServerResourcesTool;
use Pterodactyl\Mcp\Tools\SendConsoleCommandTool;
use Pterodactyl\Mcp\Tools\UpdateDatabaseHostTool;
use Pterodactyl\Mcp\Tools\UpdateMountTargetsTool;
use Pterodactyl\Mcp\Tools\UpdateScheduleTaskTool;
use Pterodactyl\Mcp\Prompts\InspectDatabasePrompt;
use Pterodactyl\Mcp\Support\HydrodactylToolSearch;
use Pterodactyl\Mcp\Tools\GetCustomNavigationTool;
use Pterodactyl\Mcp\Tools\ListNodeAllocationsTool;
use Pterodactyl\Mcp\Tools\SetServerSuspensionTool;
use Pterodactyl\Mcp\Tools\UpdateServerDetailsTool;
use Pterodactyl\Mcp\Prompts\EditScheduleTaskPrompt;
use Pterodactyl\Mcp\Prompts\ManageAllocationPrompt;
use Pterodactyl\Mcp\Tools\DeleteNodeAllocationTool;
use Pterodactyl\Mcp\Tools\SetPrimaryAllocationTool;
use Pterodactyl\Mcp\Tools\UpdateNodeAllocationTool;
use Pterodactyl\Mcp\Tools\UpdateStartupCommandTool;
use Pterodactyl\Mcp\Tools\CreateNodeAllocationsTool;
use Pterodactyl\Mcp\Tools\UpdateStartupVariableTool;
use Pterodactyl\Mcp\Prompts\TroubleshootServerPrompt;
use Pterodactyl\Mcp\Support\HydrodactylServerContext;
use Pterodactyl\Mcp\Tools\GetDatabaseCredentialsTool;
use Pterodactyl\Mcp\Tools\RotateDatabasePasswordTool;
use Pterodactyl\Mcp\Tools\UpdateCustomNavigationTool;

#[Name('Hydrodactyl')]
#[Version('1.0.0')]
#[Cacheable(ttlMs: 300000, scope: CacheScope::Private)]
#[Instructions('This server exposes Hydrodactyl game servers to MCP clients. Use search_tools to discover the available tools and their input schemas, then call them through execute_tools. Call get-account first to learn the authenticated role, MCP scopes and accessible servers. Use list-servers to discover the UUID of a server, then pass that UUID to the other tools. Read hydrodactyl://servers or hydrodactyl://servers/{uuid} for a JSON overview. Access is scoped to the permissions of the account API key used to connect, and the key may also carry MCP scopes. Server owners have full control of their servers; subusers only get their assigned permissions; panel administrators need the admin scope for panel-wide tools. Write tools accept idempotency_key for safe retries, and the main destructive tools accept dry_run for a preview. Power and file write tools change server state; only use them when the user explicitly asks.')]
class HydrodactylServer extends Server
{
    public int $maxPaginationLength = 100;

    public int $defaultPaginationLength = 100;

    protected function boot(): void
    {
        $this->addCapability(self::CAPABILITY_COMPLETIONS);
    }

    public function createContext(): ServerContext
    {
        $name = $this->resolveAttribute(Name::class);
        $version = $this->resolveAttribute(Version::class);
        $instructions = $this->resolveAttribute(Instructions::class);

        return new HydrodactylServerContext(
            supportedProtocolVersions: $this->supportedProtocolVersion ?: ProtocolVersion::serverSupported(),
            serverCapabilities: $this->resolvedCapabilities(),
            implementation: new Implementation(
                name: $name->value ?? $this->name,
                version: $version->value ?? $this->version,
                icons: $this->resolvedIcons(),
            ),
            instructions: $instructions->value ?? $this->instructions,
            maxPaginationLength: $this->maxPaginationLength,
            defaultPaginationLength: $this->defaultPaginationLength,
            tools: [HydrodactylToolSearch::class => $this->catalog],
            resources: $this->resources,
            prompts: $this->prompts,
            headers: $this->transport instanceof HttpTransport ? $this->transport->headers() : null,
            skills: $this->skills,
        );
    }

    /**
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $catalog = [
        ListServersTool::class,
        GetAccountTool::class,
        GetServerTool::class,
        GetServerContextTool::class,
        GetServerResourcesTool::class,
        GetServerStartupTool::class,
        ListFilesTool::class,
        ReadFileTool::class,
        GetServerLogsTool::class,
        GetServerActivityTool::class,
        ListAllocationsTool::class,
        CreateAllocationTool::class,
        UpdateAllocationTool::class,
        SetPrimaryAllocationTool::class,
        DeleteAllocationTool::class,
        ListSubusersTool::class,
        CreateSubuserTool::class,
        UpdateSubuserTool::class,
        DeleteSubuserTool::class,
        ListDatabasesTool::class,
        CreateDatabaseTool::class,
        RotateDatabasePasswordTool::class,
        DeleteDatabaseTool::class,
        GetDatabaseCredentialsTool::class,
        RenameServerTool::class,
        ReinstallServerTool::class,
        SetDockerImageTool::class,
        SetEggTool::class,
        UpdateStartupVariableTool::class,
        UpdateStartupCommandTool::class,
        ListSchedulesTool::class,
        CreateScheduleTool::class,
        UpdateScheduleTool::class,
        DeleteScheduleTool::class,
        RunScheduleTool::class,
        CreateScheduleTaskTool::class,
        UpdateScheduleTaskTool::class,
        DeleteScheduleTaskTool::class,
        ListBackupsTool::class,
        CreateBackupTool::class,
        DeleteBackupTool::class,
        RestoreBackupTool::class,
        DownloadBackupTool::class,
        ToggleBackupLockTool::class,
        SendPowerActionTool::class,
        SendConsoleCommandTool::class,
        WriteFileTool::class,
        CreateDirectoryTool::class,
        RenameFileTool::class,
        DeleteFilesTool::class,
        CopyFileTool::class,
        CompressFilesTool::class,
        DecompressFileTool::class,
        ChmodFilesTool::class,
        GetFileDownloadUrlTool::class,
        GetFileUploadUrlTool::class,
        ListUsersTool::class,
        GetUserTool::class,
        CreateUserTool::class,
        UpdateUserTool::class,
        DeleteUserTool::class,
        ListNodesTool::class,
        GetNodeTool::class,
        CreateNodeTool::class,
        UpdateNodeTool::class,
        ResetNodeTokenTool::class,
        DeleteNodeTool::class,
        ListLocationsTool::class,
        CreateLocationTool::class,
        UpdateLocationTool::class,
        DeleteLocationTool::class,
        ListNodeAllocationsTool::class,
        CreateNodeAllocationsTool::class,
        UpdateNodeAllocationTool::class,
        DeleteNodeAllocationTool::class,
        ListDatabaseHostsTool::class,
        GetDatabaseHostTool::class,
        CreateDatabaseHostTool::class,
        UpdateDatabaseHostTool::class,
        DeleteDatabaseHostTool::class,
        ListMountsTool::class,
        GetMountTool::class,
        CreateMountTool::class,
        UpdateMountTool::class,
        DeleteMountTool::class,
        UpdateMountTargetsTool::class,
        ListNestsTool::class,
        CreateNestTool::class,
        UpdateNestTool::class,
        DeleteNestTool::class,
        ListEggsTool::class,
        GetEggTool::class,
        CreateEggTool::class,
        UpdateEggTool::class,
        DeleteEggTool::class,
        CreateEggVariableTool::class,
        UpdateEggVariableTool::class,
        DeleteEggVariableTool::class,
        ListAdminServersTool::class,
        CreateServerTool::class,
        DeleteServerTool::class,
        UpdateServerBuildTool::class,
        UpdateServerDetailsTool::class,
        SetServerSuspensionTool::class,
        TransferServerTool::class,
        GetSettingsTool::class,
        UpdateSettingsTool::class,
        GetBrandingTool::class,
        UpdateBrandingTool::class,
        GetCustomNavigationTool::class,
        UpdateCustomNavigationTool::class,
        GetServerConsoleTool::class,
        GetServerTpsTool::class,
        ListElytraJobsTool::class,
        GetElytraJobTool::class,
        CancelElytraJobTool::class,
    ];

    protected array $resources = [
        ServersResource::class,
        ServerResource::class,
    ];

    protected array $prompts = [
        TroubleshootServerPrompt::class,
        AuditServerPrompt::class,
        RestoreBackupPrompt::class,
        TuneSchedulePrompt::class,
        EditScheduleTaskPrompt::class,
        InspectDatabasePrompt::class,
        ManageAllocationPrompt::class,
    ];
}
