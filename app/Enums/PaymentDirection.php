<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentDirection: string
{
    /** From a customer, against invoices. */
    case Received = 'received';

    /** To a vendor, against bills. */
    case Made = 'made';
}
