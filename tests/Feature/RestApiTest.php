<?php

namespace Tests\Feature;

use App\Enums\MedicineStatus;
use App\Enums\PatientStatus;
use App\Models\ApiToken;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_and_receive_api_token(): void
    {
        $user = User::factory()->create([
            'email' => 'mobile@example.test',
            'password' => 'secret-password',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'mobile@example.test',
            'password' => 'secret-password',
            'device_name' => 'Android Kasir',
            'expires_in_days' => 7,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonStructure([
                'data' => ['access_token', 'expires_at', 'user'],
            ]);

        $plainToken = $response->json('data.access_token');

        $this->assertIsString($plainToken);
        $this->assertStringStartsWith('aptk_', $plainToken);
        $this->assertDatabaseHas('api_tokens', [
            'user_id' => $user->id,
            'name' => 'Android Kasir',
            'token_hash' => hash('sha256', $plainToken),
        ]);
    }

    public function test_protected_api_route_requires_bearer_token(): void
    {
        $this->getJson('/api/v1/patients')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Token API dibutuhkan.');
    }

    public function test_api_validation_errors_use_standard_json_shape(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validasi gagal.')
            ->assertJsonStructure([
                'errors' => ['email', 'password'],
            ]);
    }

    public function test_patient_index_supports_mobile_query_parameters(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        Patient::factory()->create([
            'patient_number' => 'RM-API-001',
            'name' => 'Budi Santoso',
            'status' => PatientStatus::Active,
            'city' => 'Bandung',
        ]);

        Patient::factory()->create([
            'patient_number' => 'RM-API-002',
            'name' => 'Siti Aminah',
            'status' => PatientStatus::Inactive,
            'city' => 'Bandung',
        ]);

        $response = $this->withToken($token)
            ->getJson('/api/v1/patients?search=Budi&filter[status]=active&sort=name&per_page=1');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.patient_number', 'RM-API-001')
            ->assertJsonPath('data.0.status.value', 'active')
            ->assertJsonPath('meta.pagination.per_page', 1)
            ->assertJsonPath('meta.pagination.total', 1);
    }

    public function test_core_api_resources_can_be_read(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $medicine = Medicine::factory()->create([
            'name' => 'Paracetamol API',
            'manual_cost_reference' => 9000,
            'status' => MedicineStatus::Active,
        ]);

        $stock = MedicineStock::factory()->create([
            'medicine_id' => $medicine->id,
            'quantity' => 25,
        ]);

        $doctor = Doctor::factory()->create(['name' => 'dr API']);
        $sale = Sale::factory()->create();

        $this->withToken($token)
            ->getJson('/api/v1/medicines?search=Paracetamol&filter[status]=active')
            ->assertOk()
            ->assertJsonPath('data.0.id', $medicine->id)
            ->assertJsonPath('data.0.name', 'Paracetamol API')
            ->assertJsonPath('data.0.prices.cost_reference', '9000.00')
            ->assertJsonPath('data.0.prices.cost_reference_source', 'manual');

        $this->withToken($token)
            ->getJson('/api/v1/doctors/'.$doctor->id)
            ->assertOk()
            ->assertJsonPath('data.id', $doctor->id)
            ->assertJsonPath('data.name', 'dr API');

        $this->withToken($token)
            ->getJson('/api/v1/stocks/'.$stock->id)
            ->assertOk()
            ->assertJsonPath('data.id', $stock->id)
            ->assertJsonPath('data.quantity', '25.00');

        $this->withToken($token)
            ->getJson('/api/v1/sales/'.$sale->id)
            ->assertOk()
            ->assertJsonPath('data.id', $sale->id)
            ->assertJsonPath('data.sale_number', $sale->sale_number);
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_api_docs_use_standard_success_response(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)
            ->getJson('/api/v1/docs')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.version', 'v1')
            ->assertJsonPath('data.authentication.type', 'Bearer Token');
    }

    public function test_api_not_found_errors_use_standard_json_shape(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)
            ->getJson('/api/v1/patients/999999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null);
    }

    private function tokenFor(User $user): string
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $user->roles()->syncWithoutDetaching(Role::query()->where('name', 'super-admin')->firstOrFail());

        $plainToken = 'test_'.Str::random(48);

        ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => 'Feature Test',
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => [
                'auth.logout',
                'profile.view',
                'docs.view',
                'patients.view',
                'medicines.view',
                'doctors.view',
                'sales.view',
                'stocks.view',
            ],
            'expires_at' => now()->addDay(),
        ]);

        return $plainToken;
    }
}
