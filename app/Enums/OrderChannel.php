<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderChannel: string
{
    case Online = 'online';
    case DineIn = 'dine_in';
    case Counter = 'counter';
    case Takeaway = 'takeaway';
    case Phone = 'phone';
}
