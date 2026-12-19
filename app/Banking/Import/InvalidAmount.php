<?php

declare(strict_types=1);

namespace App\Banking\Import;

use RuntimeException;

/** A cell that does not read as an amount; reported against its row. */
final class InvalidAmount extends RuntimeException {}
