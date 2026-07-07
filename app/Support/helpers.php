<?php

use App\Support\FormatterService;

if (! function_exists('formatter')) {
    function formatter(): FormatterService
    {
        return app(FormatterService::class);
    }
}

if (! function_exists('currency')) {
    function currency(mixed $value, ?int $digits = null): string
    {
        return formatter()->formatCurrency($value, $digits);
    }
}

if (! function_exists('number')) {
    function number(mixed $value, ?int $digits = null): string
    {
        return formatter()->formatNumber($value, $digits);
    }
}

if (! function_exists('date_id')) {
    function date_id(mixed $value, ?string $format = null): string
    {
        return formatter()->formatDate($value, $format);
    }
}

if (! function_exists('datetime_id')) {
    function datetime_id(mixed $value, ?string $format = null): string
    {
        return formatter()->formatDateTime($value, $format);
    }
}

if (! function_exists('time_id')) {
    function time_id(mixed $value, ?string $format = null): string
    {
        return formatter()->formatTime($value, $format);
    }
}

if (! function_exists('percentage')) {
    function percentage(mixed $value, int $digits = 2): string
    {
        return formatter()->formatPercentage($value, $digits);
    }
}

if (! function_exists('phone')) {
    function phone(?string $value): string
    {
        return formatter()->formatPhone($value);
    }
}

if (! function_exists('nik')) {
    function nik(?string $value): string
    {
        return formatter()->formatNIK($value);
    }
}

if (! function_exists('npwp')) {
    function npwp(?string $value): string
    {
        return formatter()->formatNPWP($value);
    }
}

if (! function_exists('invoice')) {
    function invoice(?string $value): string
    {
        return formatter()->formatInvoice($value);
    }
}

if (! function_exists('input_datetime')) {
    function input_datetime(mixed $value): ?string
    {
        return formatter()->formatInputDateTime($value);
    }
}
