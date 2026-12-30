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
    public function resolve(array $source, array $variables, ?string $inferredChannel = null): ?array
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
        } elseif ($current === null && in_array($provider, ['vanilla', 'fabric', 'quilt'], true)) {
            $current = self::minecraftChannel($raw);
        }
        if ($current === null && is_string($inferredChannel) && $inferredChannel !== '') {
            foreach ($options as $option) {
                if (strcasecmp($option['value'], $inferredChannel) === 0) {
                    $current = $option['value'];
                    break;
                }
            }
        }

        return [
            'variable' => $variable,
            'current' => $current,
            'current_value' => $raw,
            'options' => $options,
        ];
    }

    /**
     * Resolve the Minecraft release channel represented by a version value.
     * Concrete releases belong to the stable channel and concrete snapshots
     * (weekly snapshots, pre-releases and release candidates) to snapshot.
     */
    public static function minecraftChannel(string $value): ?string
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return null;
        }
        if ($value === 'latest') {
            return 'latest';
        }
        if ($value === 'snapshot') {
            return 'snapshot';
        }
        if (preg_match('/^\d+(?:\.\d+)*$/', $value)) {
            return 'latest';
        }
        if (
            preg_match('/^\d{2}w\d{2}[a-z]+$/', $value)
            || preg_match('/^[ab]\d+(?:\.\d+)+[a-z]?$/', $value)
            || preg_match('/^\d+(?:\.\d+)*-(?:pre|rc|snapshot)(?:-?\d+)?$/', $value)
        ) {
            return 'snapshot';
        }

        return null;
    }

    /**
     * @param array{options: array<int, array{value: string, label: string}>} $channel
     *
     * @return array{value: string, label: string, variables?: array<string, string>}|null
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
