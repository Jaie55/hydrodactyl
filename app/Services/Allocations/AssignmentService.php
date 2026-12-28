<?php

namespace Pterodactyl\Services\Allocations;

use IPTools\Network;
use Pterodactyl\Models\Node;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Contracts\Repository\AllocationRepositoryInterface;
use Pterodactyl\Exceptions\Service\Allocation\CidrOutOfRangeException;
use Pterodactyl\Exceptions\Service\Allocation\PortOutOfRangeException;
use Pterodactyl\Exceptions\Service\Allocation\InvalidPortMappingException;
use Pterodactyl\Exceptions\Service\Allocation\TooManyPortsInRangeException;

class AssignmentService
{
    public const CIDR_MAX_BITS = 25;
    public const CIDR_MIN_BITS = 32;
    public const PORT_FLOOR = 1024;
    public const PORT_CEIL = 65535;
    public const PORT_RANGE_LIMIT = 100000;
    public const PORT_RANGE_REGEX = '/^(\d{4,5})-(\d{4,5})$/';

    /**
     * AssignmentService constructor.
     */
    public function __construct(protected AllocationRepositoryInterface $repository, protected ConnectionInterface $connection)
    {
    }

    /**
     * Insert allocations into the database and link them to a specific node.
     *
     * @return array{created: int, skipped: int}
     *
     * @throws DisplayException
     * @throws CidrOutOfRangeException
     * @throws InvalidPortMappingException
     * @throws PortOutOfRangeException
     * @throws TooManyPortsInRangeException
     */
    public function handle(Node $node, array $data): array
    {
        $input = (string) $data['allocation_ip'];
        $parts = explode('/', $input);
        $prefix = null;

        if (count($parts) > 2) {
            throw new CidrOutOfRangeException();
        }

        if (count($parts) === 2) {
            $prefix = $parts[1];
            if (!ctype_digit($prefix) || (int) $prefix > self::CIDR_MIN_BITS || (int) $prefix < self::CIDR_MAX_BITS) {
                throw new CidrOutOfRangeException();
            }
        }

        $host = $parts[0];
        $underlying = filter_var($host, FILTER_VALIDATE_IP)
            ? $host
            : gethostbyname($host);

        if (!filter_var($underlying, FILTER_VALIDATE_IP)) {
            throw new DisplayException(__('exceptions.allocations.invalid_ip_resolved', ['ip' => $underlying, 'input' => $input]));
        }

        try {
            $parsed = Network::parse(is_null($prefix) ? $underlying : $underlying . '/' . $prefix);
        } catch (\Exception $exception) {
            throw new DisplayException(__('exceptions.allocations.parse_failed', ['ip' => $input, 'error' => $exception->getMessage()]), $exception);
        }

        return $this->connection->transaction(function () use ($parsed, $data, $node) {
            $before = $this->connection->table('allocations')->where('node_id', $node->id)->count();
            $attempts = 0;

            foreach ($parsed as $ip) {
                foreach ($data['allocation_ports'] as $port) {
                    if (!is_digit($port) && !preg_match(self::PORT_RANGE_REGEX, $port)) {
                        throw new InvalidPortMappingException($port);
                    }

                    $insertData = [];
                    if (preg_match(self::PORT_RANGE_REGEX, $port, $matches)) {
                        $block = range($matches[1], $matches[2]);

                        if (count($block) > self::PORT_RANGE_LIMIT) {
                            throw new TooManyPortsInRangeException();
                        }

                        if ((int) $matches[1] <= self::PORT_FLOOR || (int) $matches[2] > self::PORT_CEIL) {
                            throw new PortOutOfRangeException();
                        }

                        foreach ($block as $unit) {
                            $ipString = $ip->__toString();

                            // Validate the IP string before insertion
                            if (!filter_var($ipString, FILTER_VALIDATE_IP)) {
                                throw new DisplayException(__('exceptions.allocations.invalid_ip_generated', ['ip' => $ipString]));
                            }

                            $insertData[] = [
                                'node_id' => $node->id,
                                'ip' => $ipString,
                                'port' => (int) $unit,
                                'ip_alias' => array_get($data, 'allocation_alias'),
                                'server_id' => null,
                            ];
                        }
                    } else {
                        if ((int) $port <= self::PORT_FLOOR || (int) $port > self::PORT_CEIL) {
                            throw new PortOutOfRangeException();
                        }

                        $ipString = $ip->__toString();

                        // Validate the IP string before insertion
                        if (!filter_var($ipString, FILTER_VALIDATE_IP)) {
                            throw new DisplayException(__('exceptions.allocations.invalid_ip_generated', ['ip' => $ipString]));
                        }

                        $insertData[] = [
                            'node_id' => $node->id,
                            'ip' => $ipString,
                            'port' => (int) $port,
                            'ip_alias' => array_get($data, 'allocation_alias'),
                            'server_id' => null,
                        ];
                    }

                    $attempts += count($insertData);
                    $this->repository->insertIgnore($insertData);
                }
            }

            $after = $this->connection->table('allocations')->where('node_id', $node->id)->count();
            $created = max(0, $after - $before);

            return [
                'created' => $created,
                'skipped' => max(0, $attempts - $created),
            ];
        });
    }
}
