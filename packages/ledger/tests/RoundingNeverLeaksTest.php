<?php

declare(strict_types=1);

use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/*
| SRS §9 invariant test 5 — rounding never leaks.
|
| A property test over allocation: for random totals and ratio combinations,
| the allocated parts sum to the whole exactly and each part is within one
| minor unit of its exact share. The seed is printed on failure so a failing
| case can be replayed.
*/

const ROUNDING_ITERATIONS = 2000;

/**
 * @return list<array{int}>
 */
function roundingSeeds(): array
{
    return [[(int) (getenv('LEDGER_SEED') ?: random_int(1, PHP_INT_MAX))]];
}

it('allocates every total exactly across random ratios', function (int $seed): void {
    mt_srand($seed);

    for ($i = 0; $i < ROUNDING_ITERATIONS; $i++) {
        $total = mt_rand(-10_000_000_000, 10_000_000_000);
        $ratios = array_map(fn () => mt_rand(0, 1_000_000), range(1, mt_rand(1, 12)));

        if (array_sum($ratios) === 0) {
            $ratios[0] = 1;
        }

        $parts = Money::of($total, 'USD')->allocate(...$ratios);
        $ratioSum = (string) array_sum($ratios);

        expect(count($parts))->toBe(count($ratios), "seed {$seed}, iteration {$i}")
            ->and(Money::sum('USD', $parts)->amount)->toBe($total, "seed {$seed}, iteration {$i}");

        foreach ($parts as $k => $part) {
            $exact = bcdiv(bcmul((string) $total, (string) $ratios[$k], 0), $ratioSum, 10);
            $distance = bcsub((string) $part->amount, $exact, 10);

            expect(bccomp(ltrim($distance, '-'), '1', 10))->toBeLessThan(1, "seed {$seed}, iteration {$i}, part {$k}");
        }
    }
})->with(roundingSeeds());

it('apportions tax across invoice lines without losing a cent', function (int $seed): void {
    mt_srand($seed);

    for ($i = 0; $i < ROUNDING_ITERATIONS; $i++) {
        // Random line totals and a random tax rate up to 30% with 4 decimal places.
        $lines = array_map(fn () => mt_rand(1, 50_000_000), range(1, mt_rand(1, 20)));
        $rate = bcdiv((string) mt_rand(0, 300_000), '1000000', 6);

        $subtotal = Money::of(array_sum($lines), 'PKR');
        $tax = $subtotal->multiply($rate);
        $perLine = $tax->allocate(...$lines);

        expect(Money::sum('PKR', $perLine)->equals($tax))->toBeTrue("seed {$seed}, iteration {$i}");
    }
})->with(roundingSeeds());

it('converts foreign amounts with a fixed, symmetric rounding rule', function (int $seed): void {
    mt_srand($seed);

    for ($i = 0; $i < ROUNDING_ITERATIONS; $i++) {
        $amount = mt_rand(1, 1_000_000_000);
        $value = mt_rand(0, 500).'.'.str_pad((string) mt_rand(0, 99_999_999), 8, '0', STR_PAD_LEFT);

        if (bccomp($value, '0', 8) === 0) {
            continue;
        }

        $rate = new ExchangeRate($value);

        $up = $rate->convert(Money::of($amount, 'EUR'), new Currency('USD'));
        $exact = $rate->exactConversion(Money::of($amount, 'EUR'), new Currency('USD'));

        expect(bccomp(ltrim(bcsub((string) $up->amount, $exact, 10), '-'), '0.5', 10))
            ->toBeLessThan(1, "seed {$seed}, iteration {$i}");
    }
})->with(roundingSeeds());
