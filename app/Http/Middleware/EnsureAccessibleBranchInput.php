<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccessibleBranchInput
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->canAccessAllBranches()) {
            return $next($request);
        }

        foreach ($this->branchIds($request->all()) as $branchId) {
            if (! $user->canAccessBranch($branchId)) {
                abort(403, 'Cabang tidak berada dalam akses pengguna.');
            }
        }

        return $next($request);
    }

    /**
     * @param  array<string|int, mixed>  $input
     * @return list<int>
     */
    private function branchIds(array $input): array
    {
        $ids = [];

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                if (is_string($key) && str_ends_with($key, 'branch_ids')) {
                    foreach ($value as $branchId) {
                        if (is_numeric($branchId) && (int) $branchId > 0) {
                            $ids[] = (int) $branchId;
                        }
                    }
                }

                $ids = [...$ids, ...$this->branchIds($value)];

                continue;
            }

            if (is_string($key) && str_ends_with($key, 'branch_id') && is_numeric($value) && (int) $value > 0) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique($ids));
    }
}
