<?php

namespace Pterodactyl\Mcp\Support;

use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Primitive;
use Illuminate\Support\Collection;
use Illuminate\Container\Container;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tools\ToolSearch;

class HydrodactylServerContext extends ServerContext
{
    /**
     * @return Collection<int, Tool>
     */
    public function tools(): Collection
    {
        $configuredTools = collect($this->tools)->map(function ($tool, $key): Tool|ToolSearch|string {
            if ($key === HydrodactylToolSearch::class) {
                if (!is_array($tool)) {
                    throw new \InvalidArgumentException('The HydrodactylToolSearch::class entry must contain an array of tools.');
                }

                return new HydrodactylToolSearch($tool);
            }

            if ($key === ToolSearch::class) {
                if (!is_array($tool)) {
                    throw new \InvalidArgumentException('The ToolSearch::class entry must contain an array of tools.');
                }

                return new ToolSearch($tool);
            }

            if (is_array($tool)) {
                throw new \InvalidArgumentException('Tool groups must use ToolSearch::class as their key.');
            }

            return $tool;
        });

        $hasToolSearch = $configuredTools->contains(
            fn (Tool|ToolSearch|string $tool): bool => $tool instanceof ToolSearch,
        );

        $tools = $configuredTools->flatMap(
            fn (Tool|ToolSearch|string $tool): array => $tool instanceof ToolSearch ? $tool->tools() : [$tool],
        );

        $tools = $this->resolvePrimitives($tools);

        if ($hasToolSearch) {
            $duplicate = $tools->map(fn (Tool $tool): string => $tool->name())->duplicates()->first();

            if (is_string($duplicate)) {
                throw new \InvalidArgumentException("Duplicate server tool name [{$duplicate}].");
            }
        }

        return $tools;
    }

    /**
     * @param Collection<int, Tool|string> $primitives
     *
     * @return Collection<int, Tool>
     */
    private function resolvePrimitives(Collection $primitives): Collection
    {
        return $primitives
            ->map(fn (Tool|string $primitive): Tool => is_string($primitive)
                ? Container::getInstance()->make($primitive)
                : $primitive)
            ->filter(fn (Primitive $primitive): bool => $primitive->eligibleForRegistration())
            ->values();
    }
}
