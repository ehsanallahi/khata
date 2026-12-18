<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests boot the application and run against PostgreSQL (khata_test).
| Never SQLite: the tenancy and ledger invariants depend on Postgres
| constraints and triggers.
|
| Unit tests and packages/ledger/tests run without the framework.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
