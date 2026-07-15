<?php

namespace App\Services\Master;

use App\Enums\LoyaltyPointTransactionType;
use App\Enums\MembershipStatus;
use App\Models\LoyaltyPointTransaction;
use App\Models\MembershipLevel;
use App\Models\PatientMembership;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoyaltyPointService
{
    /**
     * @return Builder<LoyaltyPointTransaction>
     */
    public function query(?string $type = null, ?string $patientId = null): Builder
    {
        return LoyaltyPointTransaction::query()
            ->with([
                'patient:id,patient_number,name',
                'membership:id,member_number,point_balance',
                'sale:id,sale_number,grand_total',
                'creator:id,name,email',
            ])
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', $type))
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->latest('occurred_at')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createManual(array $data, User $actor): LoyaltyPointTransaction
    {
        $this->authorizePermission($actor, 'loyalty-points.create');

        return DB::transaction(function () use ($data, $actor): LoyaltyPointTransaction {
            $membership = PatientMembership::query()
                ->with('patient')
                ->lockForUpdate()
                ->findOrFail($data['patient_membership_id']);

            if (! $membership->patient?->isAccessibleTo($actor)) {
                throw new AuthorizationException('Membership pasien berada di luar cabang yang dapat diakses.');
            }

            $type = LoyaltyPointTransactionType::from($data['type']);
            $points = (int) $data['points'];

            if ($type->isDebit()) {
                $points *= -1;
            }

            return $this->record($membership, $type, $points, $actor, [
                'expires_at' => $data['expires_at'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'description' => $data['description'] ?? null,
            ]);
        });
    }

    public function earnFromSale(Sale $sale, User $actor): ?LoyaltyPointTransaction
    {
        $actor->authorizeBranch($sale->branch_id);

        if ($sale->patient_id === null || (float) $sale->grand_total <= 0) {
            return null;
        }

        return DB::transaction(function () use ($sale, $actor): ?LoyaltyPointTransaction {
            $membership = $this->activeMembership((int) $sale->patient_id);

            if ($membership === null) {
                return null;
            }

            $points = (int) floor((float) $sale->grand_total / 1000);

            if ($points < 1) {
                return null;
            }

            return $this->record($membership, LoyaltyPointTransactionType::Earn, $points, $actor, [
                'sale_id' => $sale->id,
                'expires_at' => $sale->sale_date?->copy()->addYear()->toDateString() ?? now()->addYear()->toDateString(),
                'reference_number' => $sale->sale_number,
                'description' => 'Perolehan poin dari penjualan '.$sale->sale_number.'.',
            ]);
        });
    }

    public function reverseSaleEarn(Sale $sale, User $actor): void
    {
        $actor->authorizeBranch($sale->branch_id);

        if ($sale->patient_id === null) {
            return;
        }

        DB::transaction(function () use ($sale, $actor): void {
            $earned = LoyaltyPointTransaction::query()
                ->where('sale_id', $sale->id)
                ->where('type', LoyaltyPointTransactionType::Earn)
                ->sum('points');

            if ($earned <= 0) {
                return;
            }

            $membership = $this->activeMembership((int) $sale->patient_id);

            if ($membership === null) {
                return;
            }

            $this->record($membership, LoyaltyPointTransactionType::Adjustment, -1 * (int) $earned, $actor, [
                'sale_id' => $sale->id,
                'reference_number' => 'VOID-'.$sale->sale_number,
                'description' => 'Pembatalan poin dari void penjualan '.$sale->sale_number.'.',
            ]);
        });
    }

    public function expireDuePoints(User $actor): int
    {
        $this->authorizePermission($actor, 'loyalty-points.create');
        $expired = 0;

        PatientMembership::query()->accessibleTo($actor)
            ->where('point_balance', '>', 0)
            ->where('status', MembershipStatus::Active)
            ->chunkById(50, function ($memberships) use (&$expired, $actor): void {
                foreach ($memberships as $membership) {
                    $points = (int) LoyaltyPointTransaction::query()
                        ->where('patient_membership_id', $membership->id)
                        ->where('type', LoyaltyPointTransactionType::Earn)
                        ->whereDate('expires_at', '<', now()->toDateString())
                        ->whereDoesntHave('sale', fn (Builder $query) => $query->where('status', 'voided'))
                        ->sum('points');

                    $alreadyExpired = (int) LoyaltyPointTransaction::query()
                        ->where('patient_membership_id', $membership->id)
                        ->where('type', LoyaltyPointTransactionType::Expired)
                        ->sum(DB::raw('ABS(points)'));

                    $due = max($points - $alreadyExpired, 0);

                    if ($due <= 0) {
                        continue;
                    }

                    $this->record($membership, LoyaltyPointTransactionType::Expired, -1 * min($due, (int) $membership->point_balance), $actor, [
                        'reference_number' => 'EXP-'.now()->format('Ymd'),
                        'description' => 'Kadaluarsa poin otomatis.',
                    ]);
                    $expired += $due;
                }
            });

        return $expired;
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola loyalty point.');
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function record(PatientMembership $membership, LoyaltyPointTransactionType $type, int $points, User $actor, array $meta = []): LoyaltyPointTransaction
    {
        $membership = PatientMembership::query()->lockForUpdate()->findOrFail($membership->id);
        $before = (int) $membership->point_balance;
        $after = $before + $points;

        if ($after < 0) {
            throw ValidationException::withMessages([
                'points' => 'Saldo poin tidak mencukupi untuk transaksi ini.',
            ]);
        }

        $membership->fill(['point_balance' => $after])->save();
        $this->syncLevelByBalance($membership);

        return LoyaltyPointTransaction::query()->create([
            'patient_id' => $membership->patient_id,
            'patient_membership_id' => $membership->id,
            'sale_id' => $meta['sale_id'] ?? null,
            'created_by' => $actor->id,
            'type' => $type,
            'points' => $points,
            'balance_before' => $before,
            'balance_after' => $after,
            'expires_at' => $meta['expires_at'] ?? null,
            'occurred_at' => now(),
            'reference_number' => $meta['reference_number'] ?? null,
            'description' => $meta['description'] ?? null,
        ]);
    }

    private function activeMembership(int $patientId): ?PatientMembership
    {
        return PatientMembership::query()
            ->where('patient_id', $patientId)
            ->where('status', MembershipStatus::Active)
            ->where(function (Builder $query): void {
                $query->whereNull('expired_at')
                    ->orWhereDate('expired_at', '>=', now()->toDateString());
            })
            ->lockForUpdate()
            ->first();
    }

    private function syncLevelByBalance(PatientMembership $membership): void
    {
        $levelId = MembershipLevel::query()
            ->where('is_active', true)
            ->where('min_points', '<=', $membership->point_balance)
            ->orderByDesc('min_points')
            ->value('id');

        if ($levelId !== null && (int) $membership->membership_level_id !== (int) $levelId) {
            $membership->fill(['membership_level_id' => $levelId])->save();
        }
    }
}
