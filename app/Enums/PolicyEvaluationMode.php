<?php

namespace App\Enums;

enum PolicyEvaluationMode: string
{
    case Preview = 'preview';
    case Shadow = 'shadow';
    case Commit = 'commit';
    case Replay = 'replay';
    case Reversal = 'reversal';

    public function isEvaluation(): bool
    {
        return in_array($this, [self::Preview, self::Shadow, self::Commit], true);
    }

    public function isCommittable(): bool
    {
        return $this === self::Commit;
    }
}
