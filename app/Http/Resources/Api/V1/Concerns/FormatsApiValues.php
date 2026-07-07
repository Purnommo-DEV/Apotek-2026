<?php

namespace App\Http\Resources\Api\V1\Concerns;

use BackedEnum;
use DateTimeInterface;

trait FormatsApiValues
{
    /**
     * @return array{value: string|int, label: string}|null
     */
    protected function enum(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof BackedEnum) {
            return [
                'value' => $value->value,
                'label' => method_exists($value, 'label') ? $value->label() : (string) $value->value,
            ];
        }

        return [
            'value' => $value,
            'label' => (string) $value,
        ];
    }

    protected function decimal(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }

    protected function dateString(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_string($value) && $value !== '') {
            return substr($value, 0, 10);
        }

        return null;
    }

    protected function dateTimeString(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : null;
    }
}
