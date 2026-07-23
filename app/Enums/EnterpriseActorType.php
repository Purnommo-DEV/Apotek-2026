<?php

namespace App\Enums;

enum EnterpriseActorType: string
{
    case Human = 'human';
    case System = 'system';
    case Simulation = 'simulation';
    case Automation = 'automation';
    case Replay = 'replay';
}
