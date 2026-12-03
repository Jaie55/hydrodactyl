<?php

namespace Pterodactyl\Mcp\Support;

class EggPayload
{
    /**
     * @param array<int, string> $images
     *
     * @return array<string, string>
     */
    public static function dockerImages(array $images): array
    {
        $result = [];

        foreach ($images as $image) {
            $image = trim((string) $image);
            if ($image === '') {
                continue;
            }

            $parts = explode('|', $image, 2);
            $result[$parts[0]] = empty($parts[1]) ? $parts[0] : $parts[1];
        }

        return $result;
    }

    public static function json(mixed $value): mixed
    {
        if (is_array($value)) {
            return json_encode($value);
        }

        return $value;
    }
}
