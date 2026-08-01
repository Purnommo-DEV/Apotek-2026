<?php

namespace Tests\Feature;

use App\Enums\CashSessionStatus;
use App\Enums\ShiftSessionStatus;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use App\Services\Master\CashService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CashTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_cash_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('cash.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_cash_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('cash.index'))
            ->assertOk();
    }

    public function test_cash_session_can_be_opened_closed_and_approved(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('cash.store'), $this->openPayload($references))
            ->assertCreated()
            ->assertJsonPath('data.status', CashSessionStatus::Open->value)
            ->assertJsonPath('data.branch_name', $references['branch']->name);

        $cashSession = CashSession::query()
            ->where('shift_session_id', $references['shift_session']->id)
            ->firstOrFail();

        $this->assertSame(CashSessionStatus::Open, $cashSession->status);
        $this->assertSame($actor->id, $cashSession->opened_by);
        $this->assertSame('500000.00', $cashSession->opening_cash);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('cash.close', $cashSession), [
                'expected_cash' => 700000,
                'actual_cash' => 680000,
                'closing_notes' => 'Selisih karena retur manual.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', CashSessionStatus::PendingApproval->value);

        $cashSession->refresh();

        $this->assertSame(CashSessionStatus::PendingApproval, $cashSession->status);
        $this->assertSame($actor->id, $cashSession->closed_by);
        $this->assertSame('-20000.00', $cashSession->variance);
        $this->assertNotNull($cashSession->closed_at);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('cash.approve', $cashSession), [
                'approval_notes' => 'Selisih diterima.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', CashSessionStatus::Approved->value);

        $cashSession->refresh();

        $this->assertSame(CashSessionStatus::Approved, $cashSession->status);
        $this->assertSame($actor->id, $cashSession->approved_by);
        $this->assertNotNull($cashSession->approved_at);
        $this->assertSame('Selisih diterima.', $cashSession->approval_notes);
    }

    public function test_cash_session_can_be_rejected_by_supervisor(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $cashSession = CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'shift_session_id' => $references['shift_session']->id,
            'opened_by' => $references['cashier']->id,
            'closed_by' => $references['cashier']->id,
            'cash_date' => '2026-06-29',
            'opening_cash' => 500000,
            'expected_cash' => 700000,
            'actual_cash' => 620000,
            'variance' => -80000,
            'status' => CashSessionStatus::PendingApproval,
            'opened_at' => now(),
            'closed_at' => now(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('cash.reject', $cashSession), [
                'approval_notes' => 'Perlu investigasi ulang.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', CashSessionStatus::Rejected->value);

        $cashSession->refresh();

        $this->assertSame(CashSessionStatus::Rejected, $cashSession->status);
        $this->assertSame($actor->id, $cashSession->approved_by);
        $this->assertNotNull($cashSession->rejected_at);
        $this->assertSame('Perlu investigasi ulang.', $cashSession->approval_notes);
    }

    public function test_stale_cash_approval_cannot_overwrite_terminal_decision(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $cashSession = CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'shift_session_id' => $references['shift_session']->id,
            'opened_by' => $references['cashier']->id,
            'closed_by' => $references['cashier']->id,
            'cash_date' => '2026-06-29',
            'opening_cash' => 500000,
            'expected_cash' => 700000,
            'actual_cash' => 700000,
            'variance' => 0,
            'status' => CashSessionStatus::PendingApproval,
            'opened_at' => now(),
            'closed_at' => now(),
        ]);
        $approveTab = CashSession::query()->findOrFail($cashSession->id);
        $rejectTab = CashSession::query()->findOrFail($cashSession->id);
        $service = app(CashService::class);

        $service->approve($approveTab, ['approval_notes' => 'Disetujui tab pertama.'], $actor);

        try {
            $service->reject($rejectTab, ['approval_notes' => 'Ditolak tab stale.'], $actor);
            $this->fail('Tab stale tidak boleh menimpa keputusan terminal.');
        } catch (ValidationException) {
            $this->assertSame(
                CashSessionStatus::Approved,
                $cashSession->refresh()->status
            );
        }
    }

    public function test_cash_cannot_be_opened_twice_for_same_shift_session(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'shift_session_id' => $references['shift_session']->id,
            'opened_by' => $actor->id,
            'cash_date' => '2026-06-29',
            'status' => CashSessionStatus::Open,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('cash.store'), $this->openPayload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shift_session_id');
    }

    public function test_cash_cannot_be_opened_for_closed_shift_session(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references([
            'shift_status' => ShiftSessionStatus::Closed,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('cash.store'), $this->openPayload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shift_session_id');
    }

    public function test_cash_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        CashSession::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('cash.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
    private function references(array $overrides = []): array
    {
        $branch = Branch::factory()->create();
        $shift = Shift::factory()->create([
            'code' => 'PG-001',
            'name' => 'Shift Pagi',
        ]);
        $cashier = User::factory()->create();

        $shiftSession = ShiftSession::factory()->create([
            'branch_id' => $branch->id,
            'shift_id' => $shift->id,
            'user_id' => $cashier->id,
            'pharmacist_id' => null,
            'shift_date' => '2026-06-29',
            'status' => $overrides['shift_status'] ?? ShiftSessionStatus::Open,
        ]);

        return [
            'branch' => $branch,
            'shift' => $shift,
            'cashier' => $cashier,
            'shift_session' => $shiftSession,
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function openPayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'shift_session_id' => $references['shift_session']->id,
            'opening_cash' => 500000,
            'opening_notes' => 'Modal kas awal.',
        ], $overrides);
    }
}
