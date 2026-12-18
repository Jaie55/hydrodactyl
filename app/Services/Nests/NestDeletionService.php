<?php

namespace Pterodactyl\Services\Nests;

use Pterodactyl\Contracts\Repository\EggRepositoryInterface;
use Pterodactyl\Contracts\Repository\NestRepositoryInterface;
use Pterodactyl\Exceptions\Service\Nest\HasEggsException;
use Pterodactyl\Exceptions\Service\HasActiveServersException;
use Pterodactyl\Contracts\Repository\ServerRepositoryInterface;

class NestDeletionService
{
    /**
     * NestDeletionService constructor.
     */
    public function __construct(
        protected ServerRepositoryInterface $serverRepository,
        protected NestRepositoryInterface $repository,
        protected EggRepositoryInterface $eggRepository,
    ) {
    }

    /**
     * Delete a nest from the system only if there are no servers or eggs attached to it.
     *
     * @throws HasActiveServersException
     */
    public function handle(int $nest): int
    {
        $count = $this->serverRepository->findCountWhere([['nest_id', '=', $nest]]);
        if ($count > 0) {
            throw new HasActiveServersException(__('exceptions.nest.delete_has_servers'));
        }

        $eggs = $this->eggRepository->findCountWhere([['nest_id', '=', $nest]]);
        if ($eggs > 0) {
            throw new HasEggsException(__('exceptions.nest.delete_has_eggs'));
        }

        return $this->repository->delete($nest);
    }
}
