<?php

namespace Pterodactyl\Services\Servers;

use Carbon\CarbonImmutable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Enums\Daemon\JwtScope;
use Pterodactyl\Models\ServerTransfer;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Nodes\NodeJWTService;
use Pterodactyl\Repositories\Eloquent\NodeRepository;
use Pterodactyl\Repositories\Wings\DaemonTransferRepository;
use Pterodactyl\Contracts\Repository\AllocationRepositoryInterface;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;

class ServerTransferService
{
    public function __construct(
        private AllocationRepositoryInterface $allocationRepository,
        private ConnectionInterface $connection,
        private DaemonTransferRepository $daemonTransferRepository,
        private NodeJWTService $nodeJWTService,
        private NodeRepository $nodeRepository,
    ) {
    }

    /**
     * Start a transfer of a server to another node.
     *
     * @param array<int, int> $additional
     *
     * @throws DisplayException
     */
    public function handle(Server $server, int $nodeId, int $allocationId, array $additional = []): ServerTransfer
    {
        $this->validate($server, $nodeId, $allocationId, $additional);

        return $this->connection->transaction(function () use ($server, $nodeId, $allocationId, $additional) {
            $transfer = new ServerTransfer();
            $transfer->server_id = $server->id;
            $transfer->old_node = $server->node_id;
            $transfer->new_node = $nodeId;
            $transfer->old_allocation = $server->allocation_id;
            $transfer->new_allocation = $allocationId;
            $transfer->old_additional_allocations = $server->allocations
                ->where('id', '!=', $server->allocation_id)
                ->pluck('id')
                ->all();
            $transfer->new_additional_allocations = $additional;
            $transfer->save();

            $this->assignAllocationsToServer($server, $nodeId, $allocationId, $additional);

            $token = $this->nodeJWTService
                ->setExpiresAt(CarbonImmutable::now()->addMinutes(15))
                ->setSubject($server->uuid)
                ->setScopes(JwtScope::ServerTransfer)
                ->handle($transfer->newNode, $server->uuid, 'sha256');

            $this->daemonTransferRepository->setServer($server)->notify($transfer->newNode, $token);

            return $transfer;
        });
    }

    /**
     * Validate that a server can be transferred to the target node and allocations.
     *
     * @param array<int, int> $additional
     *
     * @throws DisplayException
     */
    public function validate(Server $server, int $nodeId, int $allocationId, array $additional = []): void
    {
        if ((int) $server->node_id === $nodeId) {
            throw new DisplayException(__('admin.server.exceptions.transfer_same_node'));
        }

        $node = $this->nodeRepository->getNodeWithResourceUsage($nodeId);

        if (!$node->isViable($server->memory, $server->disk)) {
            throw new DisplayException(trans('admin.server.alerts.transfer_not_viable'));
        }

        $requestedAllocations = array_values(array_unique(array_map('intval', array_merge([$allocationId], $additional))));
        $available = Allocation::query()
            ->where('node_id', $nodeId)
            ->whereNull('server_id')
            ->whereIn('id', $requestedAllocations)
            ->count();

        if ($available !== count($requestedAllocations)) {
            throw new DisplayException(__('admin.server.exceptions.transfer_allocation_unavailable'));
        }

        try {
            $server->validateTransferState();
        } catch (ServerStateConflictException $exception) {
            throw new DisplayException($exception->getMessage(), $exception);
        }
    }

    /**
     * @param array<int, int> $additional
     */
    private function assignAllocationsToServer(Server $server, int $nodeId, int $allocationId, array $additional): void
    {
        $allocations = $additional;
        $allocations[] = $allocationId;

        $ids = $this->allocationRepository->getUnassignedAllocationIds($nodeId, $allocations);

        if (!empty($ids)) {
            $this->allocationRepository->updateWhereIn('id', $ids, ['server_id' => $server->id]);
        }
    }
}
