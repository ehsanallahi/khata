<?php

declare(strict_types=1);

/*
| SRS §9 invariant test 9 — import is idempotent.
|
| Needs bank statement import (FR-6.1, FR-6.2), which is phase 5. Left as an
| explicit todo so the gap is visible in every test run rather than hidden.
*/

it('creates the same lines whether a statement is imported once or twice')
    ->todo('Phase 5: bank statement CSV import with import_hash dedupe')
    ->group('invariants');
