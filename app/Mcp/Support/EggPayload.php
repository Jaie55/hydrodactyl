<?php

namespace Pterodactyl\Mcp\Support;

use Illuminate\Support\Facades\Validator;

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

    /**
     * Validate each label|image entry with the same rule the admin form uses
     * before turning the list into the label => image map stored on the egg.
     *
     * @param array<int, mixed> $images
     *
     * @return array<string, string>
     */
    public static function validatedDockerImages(array $images): array
    {
        $raw = [];

        foreach ($images as $image) {
            $image = trim((string) $image);

            if ($image !== '') {
                $raw[] = $image;
            }
        }

        Validator::make(['docker_images' => $raw], [
            'docker_images' => ['required', 'array', 'min:1'],
            'docker_images.*' => ['string', 'max:191', 'regex:/^[\w#\.\/\- ]*\|?~?[\w\.\/\-:@ ]*$/'],
        ])->validate();

        return self::dockerImages($raw);
    }

    public static function json(mixed $value): mixed
    {
        if (is_array($value)) {
            return json_encode($value);
        }

        return $value;
    }
}
