<?php

namespace Database\Seeders;

use App\Enums\BranchStatus;
use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branch = Branch::withTrashed()->firstOrNew([
            'code' => 'PST-001',
        ]);

        $branch->fill([
            'name' => 'Cabang Pusat',
            'phone' => '021-000000',
            'address' => 'Alamat pusat belum diatur',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10000',
            'status' => BranchStatus::Active,
        ])->save();

        if ($branch->trashed()) {
            $branch->restore();
        }

        foreach (range(0, 6) as $day) {
            $branch->operatingHours()->updateOrCreate([
                'day_of_week' => $day,
            ], [
                'open_time' => '08:00',
                'close_time' => '21:00',
                'is_closed' => false,
            ]);
        }

        $superAdmin = DatabaseSeeder::bootstrapAdmin();

        if ($superAdmin !== null) {
            $branch->users()->syncWithoutDetaching([
                $superAdmin->id => [
                    'is_primary' => true,
                    'status' => 'active',
                ],
            ]);
        }
    }
}
