<?php

namespace App\Enums;

enum RegulatoryShadowStatus: string
{
    case Match = 'match';
    case Mismatch = 'mismatch';
    case Blocked = 'blocked';
    case Error = 'error';
}
