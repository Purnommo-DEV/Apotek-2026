<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var array<string, list<string>>
     */
    private array $taxColumns = [
        'purchase_orders' => ['tax_total'],
        'sales' => ['tax_total'],
        'financial_records' => ['tax_total'],
        'purchase_order_items' => ['tax_base', 'tax_amount'],
        'sale_items' => ['tax_base', 'tax_amount'],
        'return_order_items' => ['tax_base', 'tax_amount'],
    ];

    public function up(): void
    {
        $this->changeTaxColumns(19, 4);
    }

    public function down(): void
    {
        $this->changeTaxColumns(15, 2);
    }

    private function changeTaxColumns(int $precision, int $scale): void
    {
        foreach ($this->taxColumns as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($table, $columns, $precision, $scale): void {
                foreach ($columns as $column) {
                    if (Schema::hasColumn($table, $column)) {
                        $blueprint->decimal($column, $precision, $scale)->default(0)->change();
                    }
                }
            });
        }
    }
};
