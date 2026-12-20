<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case CashOnDelivery = 'cod';
    case Card = 'card';
    case Cash = 'cash';
    case JazzCash = 'jazzcash';
    case Easypaisa = 'easypaisa';
}
