<?php

declare(strict_types=1);

namespace App\Banking\Import;

final readonly class ParseResult
{
    /**
     * @param  list<ParsedRow>  $rows
     * @param  list<array{row: int, message: string}>  $errors
     * @param  int  $ignored  rows with a zero amount (balance-only lines, for example)
     */
    public function __construct(
        public array $rows,
        public array $errors,
        public int $ignored,
    ) {}
}
