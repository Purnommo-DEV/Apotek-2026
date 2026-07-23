<?php

namespace App\Services\Policy\Support;

use App\Models\SystemSetting;
use App\Services\Foundation\PolicyEngine;
use App\Services\System\SystemSettingService;

final class ReadOnlyPolicyEngine extends PolicyEngine
{
    public function __construct(
        SystemSettingService $systemSettingService,
        private readonly PolicyFactCache $factCache
    ) {
        parent::__construct($systemSettingService);
        $this->systemSettingService = $systemSettingService;
    }

    private readonly SystemSettingService $systemSettingService;

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->settings()[$key] ?? null;

        return $value === null || $value === ''
            ? $default
            : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function number(string $key, float $default = 0): float
    {
        $value = $this->settings()[$key] ?? null;

        return $value === null || $value === '' ? $default : (float) $value;
    }

    /**
     * @param  list<string>  $allowed
     */
    public function string(string $key, string $default, array $allowed = []): string
    {
        $value = (string) ($this->settings()[$key] ?? $default);

        return $allowed !== [] && ! in_array($value, $allowed, true)
            ? $default
            : $value;
    }

    public function defaultMarginForClassification(?string $classification): float
    {
        $classification = $classification !== null && $classification !== ''
            ? $classification
            : 'produk_lainnya';
        $key = 'default_margin_'.$classification;
        $configured = $this->settings()[$key] ?? null;

        if ($configured !== null && $configured !== '') {
            return (float) $configured;
        }

        return (float) config(
            'pharmacy.default_margin_by_classification.'.$classification,
            $this->defaultMarkupValue()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return $this->settings();
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return $this->factCache->remember('system-settings:read-only-snapshot', function (): array {
            $defaults = collect($this->systemSettingService->definitions())
                ->mapWithKeys(fn (array $definition, string $key): array => [
                    $key => $definition['default'] ?? null,
                ])
                ->all();
            $stored = SystemSetting::query()->pluck('value', 'key')->all();

            return array_replace($defaults, $stored, $this->factCache->settingOverrides());
        });
    }
}
