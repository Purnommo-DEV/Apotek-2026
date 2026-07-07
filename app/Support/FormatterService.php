<?php

namespace App\Support;

use App\Models\SystemSetting;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Throwable;

class FormatterService
{
    /**
     * @var array<string, string|null>|null
     */
    private ?array $settings = null;

    public function formatCurrency(mixed $value, ?int $digits = null): string
    {
        $amount = $this->numeric($value);
        $digits ??= (int) $this->setting('decimal_digits', config('formatting.decimal_digits', 0));
        $symbol = (string) $this->setting('currency_symbol', config('formatting.currency_symbol', 'Rp'));
        $position = (string) $this->setting('currency_position', config('formatting.currency_position', 'before'));
        $formatted = $this->formatNumber($amount, $digits);

        return $position === 'after'
            ? trim($formatted.' '.$symbol)
            : trim($symbol.' '.$formatted);
    }

    public function formatNumber(mixed $value, ?int $digits = null): string
    {
        $digits ??= (int) $this->setting('decimal_digits', config('formatting.decimal_digits', 0));

        return number_format(
            $this->numeric($value),
            $digits,
            (string) $this->setting('decimal_separator', config('formatting.decimal_separator', ',')),
            (string) $this->setting('thousands_separator', config('formatting.thousands_separator', '.')),
        );
    }

    public function formatDate(mixed $value, ?string $format = null): string
    {
        return $this->dateValue($value)?->timezone($this->timezone())->format($format ?? $this->dateFormat()) ?? '-';
    }

    public function formatDateTime(mixed $value, ?string $format = null): string
    {
        return $this->dateValue($value)?->timezone($this->timezone())->format($format ?? $this->dateTimeFormat()) ?? '-';
    }

    public function formatTime(mixed $value, ?string $format = null): string
    {
        return $this->dateValue($value)?->timezone($this->timezone())->format($format ?? $this->timeFormat()) ?? '-';
    }

    public function formatPercentage(mixed $value, int $digits = 2): string
    {
        return $this->formatNumber($value, $digits).'%';
    }

    public function formatPhone(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        if ($digits === '') {
            return '-';
        }

        if (str_starts_with($digits, '62')) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '0')) {
            return '+62'.substr($digits, 1);
        }

        return $digits;
    }

    public function formatNIK(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        return $digits === '' ? '-' : trim(chunk_split(substr($digits, 0, 16), 4, ' '));
    }

    public function formatNPWP(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?: '';

        if (strlen($digits) < 15) {
            return $digits === '' ? '-' : $digits;
        }

        return sprintf(
            '%s.%s.%s.%s-%s.%s',
            substr($digits, 0, 2),
            substr($digits, 2, 3),
            substr($digits, 5, 3),
            substr($digits, 8, 1),
            substr($digits, 9, 3),
            substr($digits, 12, 3),
        );
    }

    public function formatInvoice(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' ? '-' : strtoupper($value);
    }

    public function formatInputDateTime(mixed $value): ?string
    {
        return $this->dateValue($value)?->format('Y-m-d\TH:i');
    }

    /**
     * @return array<string, mixed>
     */
    public function javascriptConfig(): array
    {
        return [
            'locale' => str_replace('_', '-', (string) $this->setting('locale', config('formatting.locale', 'id_ID'))),
            'timezone' => $this->timezone(),
            'currency' => $this->setting('currency', config('formatting.currency', 'IDR')),
            'currencySymbol' => $this->setting('currency_symbol', config('formatting.currency_symbol', 'Rp')),
            'currencyPosition' => $this->setting('currency_position', config('formatting.currency_position', 'before')),
            'decimalDigits' => (int) $this->setting('decimal_digits', config('formatting.decimal_digits', 0)),
            'thousandsSeparator' => $this->setting('thousands_separator', config('formatting.thousands_separator', '.')),
            'decimalSeparator' => $this->setting('decimal_separator', config('formatting.decimal_separator', ',')),
            'dateFormat' => $this->dateFormat(),
            'timeFormat' => $this->timeFormat(),
            'dateTimeFormat' => $this->dateTimeFormat(),
        ];
    }

    private function setting(string $key, mixed $fallback = null): mixed
    {
        if ($this->settings === null) {
            $this->settings = $this->loadSettings();
        }

        return $this->settings[$key] ?? $fallback;
    }

    /**
     * @return array<string, string|null>
     */
    private function loadSettings(): array
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return [];
            }

            return SystemSetting::query()->pluck('value', 'key')->all();
        } catch (Throwable) {
            return [];
        }
    }

    private function numeric(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        $normalized = str_replace(['.', ','], ['', '.'], (string) $value);

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    private function dateValue(mixed $value): ?CarbonInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        try {
            return Carbon::parse($value, $this->timezone());
        } catch (Throwable) {
            return null;
        }
    }

    private function timezone(): string
    {
        return (string) $this->setting('timezone', config('formatting.timezone', config('app.timezone', 'Asia/Jakarta')));
    }

    private function dateFormat(): string
    {
        return (string) $this->setting('date_format', config('formatting.date_format', 'd/m/Y'));
    }

    private function timeFormat(): string
    {
        return (string) $this->setting('time_format', config('formatting.time_format', 'H:i'));
    }

    private function dateTimeFormat(): string
    {
        return (string) $this->setting('datetime_format', config('formatting.datetime_format', 'd/m/Y H:i'));
    }
}
