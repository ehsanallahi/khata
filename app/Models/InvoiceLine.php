<?php

declare(strict_types=1);

namespace App\Models;

use App\Documents\DocumentLine;

final class InvoiceLine extends DocumentLine
{
    protected $table = 'invoice_lines';
}
