<?php

namespace App\Services\Policy\Support;

use Closure;

final class PolicyFactCache
{
    /**
     * @var array<string, mixed>
     */
    private array $facts = [];

    /**
     * Candidate settings exist only for the lifetime of one simulation callback.
     *
     * @var array<string, mixed>
     */
    private array $settingOverrides = [];

    public function remember(string $key, Closure $resolver): mixed
    {
        if (! array_key_exists($key, $this->facts)) {
            $this->facts[$key] = $resolver();
        }

        return $this->facts[$key];
    }

    public function clear(): void
    {
        $this->facts = [];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function withSettingOverrides(array $overrides, Closure $callback): mixed
    {
        $previous = $this->settingOverrides;
        $this->settingOverrides = array_replace($previous, $overrides);
        $this->clear();

        try {
            return $callback();
        } finally {
            $this->settingOverrides = $previous;
            $this->clear();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function settingOverrides(): array
    {
        return $this->settingOverrides;
    }
}
