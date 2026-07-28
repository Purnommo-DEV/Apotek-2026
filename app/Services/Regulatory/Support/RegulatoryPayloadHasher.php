<?php

namespace App\Services\Regulatory\Support;

use JsonException;

final class RegulatoryPayloadHasher
{
    /**
     * @throws JsonException
     */
    public static function hash(mixed $payload): string
    {
        return hash('sha256', json_encode(
            self::canonicalize($payload),
            JSON_PRESERVE_ZERO_FRACTION
                | JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
        ));
    }

    public static function canonicalize(mixed $value): mixed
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
