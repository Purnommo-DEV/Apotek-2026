<?php

namespace App\Enums;

enum PolicyDecisionState: string
{
    case Evaluated = 'evaluated';
    case NonCommittable = 'non_committable';
    case Committable = 'committable';
    case Stale = 'stale';
    case Executed = 'executed';
    case ExecutionFailed = 'execution_failed';
    case Reversed = 'reversed';
}
