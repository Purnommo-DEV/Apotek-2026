<?php

namespace App\Enums;

enum DocumentOutputFormat: string
{
    case Pdf = 'pdf';
    case Excel = 'xlsx';
    case PrintHtml = 'print_html';

    public function extension(): string
    {
        return match ($this) {
            self::Pdf => 'pdf',
            self::Excel => 'xlsx',
            self::PrintHtml => 'html',
        };
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Excel => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::PrintHtml => 'text/html; charset=UTF-8',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pdf => 'PDF',
            self::Excel => 'Microsoft Excel',
            self::PrintHtml => 'Print Friendly',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $format): string => $format->value,
            self::cases()
        );
    }
}
