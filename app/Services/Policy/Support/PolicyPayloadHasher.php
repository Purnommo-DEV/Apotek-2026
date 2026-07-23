<?php

namespace App\Services\Policy\Support;

use JsonException;

final class PolicyPayloadHasher
{
    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws JsonException
     */
    public static function hash(array $payload): string
    {
        return hash('sha256', json_encode(
            self::canonicalize($payload),
            JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        ));
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }

        return $value;
    }
}
