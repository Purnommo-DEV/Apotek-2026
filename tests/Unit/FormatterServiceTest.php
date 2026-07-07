<?php

namespace Tests\Unit;

use App\Models\SystemSetting;
use App\Support\FormatterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormatterServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_formatter_uses_default_indonesian_formatting(): void
    {
        $formatter = app(FormatterService::class);

        $this->assertSame('Rp 12.500', $formatter->formatCurrency(12500));
        $this->assertSame('12.500,50', $formatter->formatNumber(12500.5, 2));
        $this->assertSame('30/06/2026', $formatter->formatDate('2026-06-30'));
        $this->assertSame('+628123456789', $formatter->formatPhone('0812-3456-789'));
        $this->assertSame('1234 5678 9012 3456', $formatter->formatNIK('1234567890123456'));
        $this->assertSame('12.345.678.9-012.345', $formatter->formatNPWP('123456789012345'));
    }

    public function test_formatter_uses_system_setting_overrides(): void
    {
        SystemSetting::query()->create([
            'group' => 'regional',
            'key' => 'currency_symbol',
            'label' => 'Simbol Mata Uang',
            'type' => 'text',
            'value' => 'IDR',
            'sort_order' => 1,
        ]);

        SystemSetting::query()->create([
            'group' => 'regional',
            'key' => 'currency_position',
            'label' => 'Posisi Simbol',
            'type' => 'select',
            'value' => 'after',
            'sort_order' => 2,
        ]);

        $formatter = app(FormatterService::class);

        $this->assertSame('12.500 IDR', $formatter->formatCurrency(12500));
    }
}
