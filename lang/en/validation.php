<?php

declare(strict_types=1);

/*
| Application-specific validation messages. Laravel's own messages come from
| the framework's translation files and are merged with these.
*/

return [
    'journal_line_one_side' => 'Each line needs either a debit or a credit greater than zero, not both.',
    'allocations_exceed_payment' => 'The allocations add up to more than the payment.',
    'idempotency_key' => 'The Idempotency-Key header must be between 1 and 255 characters.',
];
