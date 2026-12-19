<?php

declare(strict_types=1);

namespace App\Models;

use App\Documents\DocumentLine;

final class ExpenseLine extends DocumentLine
{
    protected $table = 'expense_lines';
}
