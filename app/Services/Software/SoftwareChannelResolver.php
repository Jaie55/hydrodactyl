<?php

namespace Pterodactyl\Services\Software;

class SoftwareChannelResolver
{
    /**
     * Describe the selectable version channels for an egg source, if any.
     *
     * @param array<string, mixed> $source
     * @param array<string, string> $variables
     *
     * @return array{
     *     variable: string,
     *     current: string|null,
     *     current_value: string,
     *     options: array<int, array{value: string, label: string}>
     * }|null
     */
    public function resolve(array $source, array $variables): ?array
    {
        $provider = (string) ($source['provider'] ?? '');
        $variable = null;
        $options = [];

        switch ($provider) {
            case 'factorio':
                $variable = $source['variables']['version'] ?? 'FACTORIO_VERSION';
                $options = [
                    ['value' => 'latest', 'label' => 'stable'],
                    ['value' => 'experimental', 'label' => 'experimental'],
                ];
                break;
            case 'vanilla':
            case 'fabric':
            case 'quilt':
                $variable = $source['variables']['version'] ?? null;
                $options = [
                    ['value' => 'latest', 'label' => 'stable'],
                    ['value' => 'snapshot', 'label' => 'snapshot'],
                ];
                break;
            case 'forge':
            case 'neoforge':
                $variable = $source['variables']['build_type'] ?? null;
                $options = [
                    ['value' => 'recommended', 'label' => 'recommended'],
                    ['value' => 'latest', 'label' => 'latest'],
                ];
                break;
        }

        if (!is_string($variable) || $variable === '' || $options === []) {
            return null;
        }

        $raw = trim((string) ($variables[$variable] ?? ''));
        $current = null;
        foreach ($options as $option) {
            if (strcasecmp($option['value'], $raw) === 0) {
                $current = $option['value'];
                break;
            }
        }
        if ($raw === '') {
            $current = $options[0]['value'];
        }

        return [
            'variable' => $variable,
            'current' => $current,
            'current_value' => $raw,
            'options' => $options,
        ];
    }

    /**
     * @param array{options: array<int, array{value: string, label: string}>} $channel
     *
     * @return array{value: string, label: string}|null
     */
    public function option(array $channel, string $value): ?array
    {
        foreach ($channel['options'] as $option) {
            if (strcasecmp($option['value'], $value) === 0) {
                return $option;
            }
        }

        return null;
    }
}
