<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            BusinessAdjustmentSeeder::class,
        ]);

        $user = User::query()->updateOrCreate([
            'email' => 'superadmin@apotek.test',
        ], [
            'name' => 'Super Admin',
            'password' => Hash::make('password'),
            'status' => UserStatus::Active,
            'force_password_change' => true,
            'password_changed_at' => null,
        ]);

        $user->roles()->syncWithoutDetaching([
            Role::query()->where('name', 'super-admin')->value('id'),
        ]);

        $this->call([
            BranchSeeder::class,
            SystemSettingSeeder::class,
            DocumentNumberSettingSeeder::class,
            DoctorSeeder::class,
            PharmacistSeeder::class,
            SupplierSeeder::class,
            MedicineSeeder::class,
            ShiftSeeder::class,
            StockSeeder::class,
            PatientSeeder::class,
            PurchaseSeeder::class,
            PrescriptionSeeder::class,
            SaleSeeder::class,
            PatientQueueSeeder::class,
            MedicalExaminationSeeder::class,
            MedicalRecordSeeder::class,
            AttendanceSeeder::class,
            AuditTrailSeeder::class,
        ]);
    }
}
