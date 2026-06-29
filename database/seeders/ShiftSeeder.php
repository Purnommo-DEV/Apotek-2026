<?php

namespace Database\Seeders;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use Illuminate\Database\Seeder;

class ShiftSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $shifts = [
            [
                'code' => 'PG-001',
                'name' => 'Shift Pagi',
                'start_time' => '08:00',
                'end_time' => '15:00',
                'is_cross_day' => false,
                'notes' => 'Shift operasional pagi.',
            ],
            [
                'code' => 'SR-001',
                'name' => 'Shift Sore',
                'start_time' => '15:00',
                'end_time' => '22:00',
                'is_cross_day' => false,
                'notes' => 'Shift operasional sore.',
            ],
        ];

        foreach ($shifts as $item) {
            $shift = Shift::withTrashed()->firstOrNew([
                'code' => $item['code'],
            ]);

            $shift->fill(array_merge($item, [
                'status' => ShiftStatus::Active,
            ]))->save();

            if ($shift->trashed()) {
                $shift->restore();
            }
        }
    }
}
