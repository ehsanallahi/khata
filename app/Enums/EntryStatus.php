<?php

declare(strict_types=1);

namespace App\Enums;

enum EntryStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
}
