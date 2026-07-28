<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public static function bootstrapAdmin(): ?User
    {
        $email = strtolower(trim((string) config('production.bootstrap_admin.email')));

        return $email === ''
            ? null
            : User::query()->where('email', $email)->first();
    }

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

        $name = trim((string) config('production.bootstrap_admin.name'));
        $email = trim((string) config('production.bootstrap_admin.email'));
        $password = (string) config('production.bootstrap_admin.password');
        if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($password) < 12) {
            throw new RuntimeException(
                'INITIAL_ADMIN_NAME, INITIAL_ADMIN_EMAIL, dan INITIAL_ADMIN_PASSWORD minimal 12 karakter wajib dikonfigurasi sebelum DatabaseSeeder dijalankan.'
            );
        }

        $user = User::query()->firstOrCreate([
            'email' => strtolower($email),
        ], [
            'name' => $name,
            'password' => Hash::make($password),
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
            RegulatoryMasterSeeder::class,
            DocumentPlatformSeeder::class,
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
