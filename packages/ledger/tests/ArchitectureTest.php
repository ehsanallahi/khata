<?php

declare(strict_types=1);

/*
| SRS §2 "Package boundary": the ledger has no dependency on the application
| or on Laravel. It knows accounts, journals, entries, periods and currency —
| not invoices.
*/

arch('the ledger does not depend on the application')
    ->expect('RaviStack\Ledger')
    ->not->toUse(['App', 'Database', 'Illuminate', 'Laravel', 'Carbon']);

arch('the ledger never uses floats for money')
    ->expect('RaviStack\Ledger')
    ->not->toUse(['floatval', 'round', 'floor', 'ceil', 'number_format']);

arch('the ledger uses strict types')
    ->expect('RaviStack\Ledger')
    ->toUseStrictTypes();
