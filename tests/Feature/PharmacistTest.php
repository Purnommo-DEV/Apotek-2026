<?php

namespace Tests\Feature;

use App\Enums\PharmacistStatus;
use App\Models\Pharmacist;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PharmacistTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_pharmacist_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('pharmacists.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_pharmacist_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('pharmacists.index'))
            ->assertOk();
    }

    public function test_pharmacist_can_be_created_updated_and_soft_deleted(): void
    {
        Storage::fake('local');

        $actor = $this->superAdmin();
        $loginUser = User::factory()->create();
        $loginUser->roles()->attach(Role::query()->where('name', 'apoteker')->firstOrFail());

        $createResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->post(route('pharmacists.store'), $this->pharmacistPayload([
                'user_id' => $loginUser->id,
                'documents' => [
                    UploadedFile::fake()->create('sipa.pdf', 120, 'application/pdf'),
                ],
                'sip_histories' => [
                    [
                        'sip_number' => 'SIPA-001',
                        'issued_at' => '2026-01-01',
                        'expired_at' => '2030-01-01',
                        'is_active' => true,
                        'notes' => 'SIP aktif.',
                    ],
                    [
                        'sip_number' => 'SIPA-OLD',
                        'issued_at' => '2020-01-01',
                        'expired_at' => '2025-01-01',
                        'is_active' => false,
                        'notes' => 'SIP lama.',
                    ],
                ],
            ]), [
                'Accept' => 'application/json',
            ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.code', 'APT-001')
            ->assertJsonPath('data.user_id', $loginUser->id);

        $pharmacist = Pharmacist::query()->where('code', 'APT-001')->firstOrFail();

        $this->assertSame(2, $pharmacist->sipHistories()->count());
        $this->assertSame(1, $pharmacist->documents()->count());

        $document = $pharmacist->documents()->firstOrFail();
        Storage::disk('local')->assertExists($document->path);

        $updatePayload = $this->pharmacistPayload([
            'code' => 'APT-002',
            'name' => 'Apt. Updated',
            'status' => PharmacistStatus::Inactive->value,
            'user_id' => null,
            'sip_histories' => [
                [
                    'sip_number' => 'SIPA-002',
                    'issued_at' => '2026-02-01',
                    'expired_at' => '2031-02-01',
                    'is_active' => true,
                    'notes' => 'SIP pengganti.',
                ],
            ],
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('pharmacists.update', $pharmacist), $updatePayload)
            ->assertOk()
            ->assertJsonPath('data.code', 'APT-002')
            ->assertJsonPath('data.status', PharmacistStatus::Inactive->value);

        $pharmacist->refresh();

        $this->assertNull($pharmacist->user_id);
        $this->assertSame('Apt. Updated', $pharmacist->name);
        $this->assertSame(1, $pharmacist->sipHistories()->count());
        $this->assertDatabaseHas('pharmacist_sip_histories', [
            'pharmacist_id' => $pharmacist->id,
            'sip_number' => 'SIPA-002',
            'is_active' => true,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('pharmacists.destroy', $pharmacist))
            ->assertOk();

        $this->assertSoftDeleted('pharmacists', ['id' => $pharmacist->id]);
    }

    public function test_pharmacist_sip_history_expired_at_must_be_after_issued_at(): void
    {
        $actor = $this->superAdmin();
        $payload = $this->pharmacistPayload([
            'sip_histories' => [
                [
                    'sip_number' => 'SIPA-001',
                    'issued_at' => '2026-01-01',
                    'expired_at' => '2025-01-01',
                    'is_active' => true,
                    'notes' => null,
                ],
            ],
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('pharmacists.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sip_histories.0.expired_at');
    }

    public function test_pharmacist_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();
        Pharmacist::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('pharmacists.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function pharmacistPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'user_id' => null,
            'code' => 'APT-001',
            'name' => 'Apt. Klinik Utama',
            'sip_number' => 'SIPA-001',
            'str_number' => 'STRA-001',
            'phone' => '021-111111',
            'email' => 'apoteker@example.test',
            'address' => 'Jl. Farmasi No. 1',
            'status' => PharmacistStatus::Active->value,
            'notes' => 'Apoteker reguler.',
            'sip_histories' => [
                [
                    'sip_number' => 'SIPA-001',
                    'issued_at' => '2026-01-01',
                    'expired_at' => '2030-01-01',
                    'is_active' => true,
                    'notes' => 'SIP aktif.',
                ],
            ],
        ], $overrides);
    }
}
