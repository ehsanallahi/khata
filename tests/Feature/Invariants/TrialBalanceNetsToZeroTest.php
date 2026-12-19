<?php

declare(strict_types=1);

use App\Ledger\Queries\TrialBalance;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Ledger\RandomLedger;

/*
| SRS §9 invariant test 2 — the trial balance nets to zero.
|
| Here: a year of random journal postings, before and after a hundred random
| reversals. On the full demo seeder, with reversals, voids and credit notes:
| DemoSeederTest.
*/

beforeEach(function (): void {
    LedgerFixtures::actAs(LedgerFixtures::tenant());
});

it('nets to exactly zero over a year of random postings, before and after a hundred reversals', function (): void {
    $random = new RandomLedger(RandomLedger::seed());
    $ids = $random->post(400, '2026-01-01', '2026-11-30');
    $trialBalance = app(TrialBalance::class);
    $year = [new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-12-31')];

    $before = $trialBalance->between(...$year);

    expect($before['total_net']->amount)->toBe(0, "seed {$random->seed}")
        ->and($before['total_debit']->equals($before['total_credit']))->toBeTrue()
        ->and($before['total_debit']->amount)->toBeGreaterThan(0);

    $random->reverseSome($ids, 100, '2026-12-15');

    $after = $trialBalance->between(...$year);

    expect($after['total_net']->amount)->toBe(0, "seed {$random->seed}")
        ->and($after['total_debit']->amount)->toBeGreaterThan($before['total_debit']->amount);
})->group('invariants', 'slow');

it('nets to zero for every month taken on its own', function (): void {
    $random = new RandomLedger(RandomLedger::seed());
    $random->post(150);
    $trialBalance = app(TrialBalance::class);

    for ($month = 1; $month <= 12; $month++) {
        $from = new DateTimeImmutable(sprintf('2026-%02d-01', $month));
        $net = $trialBalance->between($from, $from->modify('last day of this month'))['total_net'];

        expect($net->amount)->toBe(0, "seed {$random->seed}, month {$month}");
    }
})->group('invariants', 'slow');
