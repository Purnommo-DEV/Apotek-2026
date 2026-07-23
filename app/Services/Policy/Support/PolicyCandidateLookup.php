<?php

namespace App\Services\Policy\Support;

use App\Services\Policy\Contracts\PolicyCandidate;

final class PolicyCandidateLookup
{
    /**
     * @param  list<PolicyCandidate>  $candidates
     * @return array<string, mixed>
     */
    public static function effects(array $candidates, string $domain): array
    {
        foreach (array_reverse($candidates) as $candidate) {
            if ($candidate->domain === $domain) {
                return $candidate->effects;
            }
        }

        return [];
    }
}
