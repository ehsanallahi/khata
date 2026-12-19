<?php

declare(strict_types=1);

namespace App\Models;

use App\Documents\DocumentLine;

final class CreditNoteLine extends DocumentLine
{
    protected $table = 'credit_note_lines';
}
