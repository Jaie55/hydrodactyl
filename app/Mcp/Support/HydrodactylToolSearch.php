<?php

namespace Pterodactyl\Mcp\Support;

use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;

class HydrodactylToolSearch extends ToolSearch
{
    /**
     * @return array<string, mixed>
     */
    public function search(string $query, int $limit): array
    {
        $result = parent::search($query, $limit);

        if (!isset($result['tools']) || !is_array($result['tools'])) {
            return $result;
        }

        $definitions = $this->resolvedTools()
            ->mapWithKeys(fn (Tool $tool): array => [$tool->name() => $tool->toArray()]);

        $result['tools'] = array_map(function (array $entry) use ($definitions): array {
            $definition = $definitions->get($entry['name'] ?? '');

            if (is_array($definition)) {
                if (isset($definition['title'])) {
                    $entry['title'] = $definition['title'];
                }

                if (isset($definition['outputSchema'])) {
                    $entry['outputSchema'] = $definition['outputSchema'];
                }
            }

            return $entry;
        }, $result['tools']);

        return $result;
    }
}
