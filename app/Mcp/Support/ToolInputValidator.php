<?php

namespace Pterodactyl\Mcp\Support;

use Illuminate\Validation\ValidationException;

class ToolInputValidator
{
    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $input
     */
    public static function validate(array $schema, array $input): void
    {
        self::validateValue('', $input, $schema);
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function validateValue(string $path, mixed $value, array $schema): void
    {
        if (is_null($value) && self::allowsNull($schema)) {
            return;
        }

        if (isset($schema['const']) && $value !== $schema['const']) {
            self::fail($path, 'must be ' . json_encode($schema['const']) . '.');
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            self::fail($path, 'must be one of: ' . implode(', ', array_map(
                fn (mixed $allowed): string => is_scalar($allowed) ? (string) $allowed : json_encode($allowed),
                $schema['enum'],
            )) . '.');
        }

        $type = $schema['type'] ?? null;

        if (is_array($type)) {
            $types = array_values(array_filter($type, 'is_string'));

            if ($value === null && in_array('null', $types, true)) {
                return;
            }

            $matched = null;

            foreach (array_diff($types, ['null']) as $candidate) {
                if (self::matchesType($value, $candidate)) {
                    $matched = $candidate;
                    break;
                }
            }

            if (is_null($matched)) {
                self::fail($path, 'must be of type ' . implode(' or ', array_diff($types, ['null'])) . '.');
            }

            $type = $matched;
        }

        if (is_null($type)) {
            if (isset($schema['properties'])) {
                $type = 'object';
            } elseif (isset($schema['items'])) {
                $type = 'array';
            }
        }

        if (!is_null($type) && !self::matchesType($value, $type)) {
            self::fail($path, 'must be of type ' . $type . '.');
        }

        if ($type === 'string' && is_string($value)) {
            if (isset($schema['minLength']) && mb_strlen($value) < (int) $schema['minLength']) {
                self::fail($path, 'must be at least ' . (int) $schema['minLength'] . ' characters.');
            }

            if (isset($schema['maxLength']) && mb_strlen($value) > (int) $schema['maxLength']) {
                self::fail($path, 'must be at most ' . (int) $schema['maxLength'] . ' characters.');
            }

            if (isset($schema['pattern']) && is_string($schema['pattern']) && @preg_match('/' . str_replace('/', '\\/', $schema['pattern']) . '/u', $value) !== 1) {
                self::fail($path, 'has an invalid format.');
            }
        }

        if (in_array($type, ['integer', 'number'], true) && (is_int($value) || is_float($value))) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                self::fail($path, 'must be at least ' . $schema['minimum'] . '.');
            }

            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                self::fail($path, 'must be at most ' . $schema['maximum'] . '.');
            }
        }

        if ($type === 'array' && is_array($value)) {
            if (!array_is_list($value)) {
                self::fail($path, 'must be a list.');
            }

            if (isset($schema['minItems']) && count($value) < (int) $schema['minItems']) {
                self::fail($path, 'must contain at least ' . (int) $schema['minItems'] . ' items.');
            }

            if (isset($schema['maxItems']) && count($value) > (int) $schema['maxItems']) {
                self::fail($path, 'must contain at most ' . (int) $schema['maxItems'] . ' items.');
            }

            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($value as $index => $item) {
                    self::validateValue(self::joinPath($path, (string) $index), $item, $schema['items']);
                }
            }
        }

        if ($type === 'object' && is_array($value)) {
            $properties = isset($schema['properties']) && is_array($schema['properties']) ? $schema['properties'] : [];
            $required = isset($schema['required']) && is_array($schema['required']) ? $schema['required'] : [];

            foreach ($required as $key) {
                if (is_string($key) && !array_key_exists($key, $value)) {
                    self::fail(self::joinPath($path, $key), 'is required.');
                }
            }

            foreach ($properties as $key => $propertySchema) {
                if (!is_string($key) || !is_array($propertySchema) || !array_key_exists($key, $value)) {
                    continue;
                }

                self::validateValue(self::joinPath($path, $key), $value[$key], $propertySchema);
            }

            if (($schema['additionalProperties'] ?? null) === false) {
                foreach (array_keys($value) as $key) {
                    if (is_string($key) && !array_key_exists($key, $properties)) {
                        self::fail(self::joinPath($path, $key), 'is not a recognized argument.');
                    }
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function allowsNull(array $schema): bool
    {
        $type = $schema['type'] ?? null;

        return is_array($type) && in_array('null', $type, true);
    }

    private static function matchesType(mixed $value, string $type): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value) && ($value === [] || !array_is_list($value)),
            'null' => is_null($value),
            default => true,
        };
    }

    private static function joinPath(string $path, string $key): string
    {
        return $path === '' ? $key : $path . '.' . $key;
    }

    private static function fail(string $path, string $message): never
    {
        $field = $path === '' ? 'arguments' : $path;

        throw ValidationException::withMessages([$field => 'The ' . $field . ' field ' . $message]);
    }
}
