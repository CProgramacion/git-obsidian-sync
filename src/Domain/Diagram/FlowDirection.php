<?php

declare(strict_types=1);

namespace App\Domain\Diagram;

enum FlowDirection: string
{
    case TopDown = 'TD';
    case LeftRight = 'LR';
    case BottomTop = 'BT';
    case RightLeft = 'RL';
}
