<?php

declare(strict_types=1);

use App\Documents\Calculator;
use App\Documents\LineInput;
use RaviStack\Ledger\Money\Currency;

/*
| Property test for document arithmetic: whatever the lines, the parts add up
| exactly, with no cent lost or invented by rounding.
*/

it('keeps every total exact under random lines, discounts and rates', function (): void {
    $seed = (int) (getenv('LEDGER_SEED') ?: random_int(1, PHP_INT_MAX));
    mt_srand($seed);
    $rates = [null, '5', '7.5', '16', '17', '12.3456'];

    for ($run = 0; $run < 500; $run++) {
        $lines = [];
        $count = mt_rand(1, 8);
        for ($i = 0; $i < $count; $i++) {
            $lines[] = new LineInput(
                description: "line {$i}",
                quantity: (string) (mt_rand(1, 40000) / 1000),
                unitPrice: mt_rand(0, 500_000),
                accountId: 1,
                taxRateId: ($r = $rates[mt_rand(0, count($rates) - 1)]) === null ? null : crc32($r),
                taxRate: $r,
            );
        }

        $currency = Currency::of('USD');
        $gross = Calculator::calculate($currency, $lines)->subtotal;
        $discount = mt_rand(0, $gross);
        $calc = Calculator::calculate($currency, $lines, $discount);

        $context = "seed {$seed}, run {$run}";
        expect($calc->subtotal)->toBe($gross, $context)
            ->and(array_sum(array_map(fn ($l) => $l->lineTotal, $calc->lines)))->toBe($gross, $context)
            ->and($calc->total)->toBe($calc->subtotal - $calc->discount + $calc->tax, $context)
            ->and(array_sum(array_map(fn ($l) => $l->discount, $calc->lines)))->toBe($discount, $context)
            ->and(array_sum(array_map(fn ($l) => $l->tax, $calc->lines)))->toBe($calc->tax, $context);

        foreach ($calc->lines as $line) {
            expect($line->discount)->toBeLessThanOrEqual($line->lineTotal, $context)
                ->and($line->tax)->toBeGreaterThanOrEqual(0, $context);
        }
    }
});

/*
| The SPA's copy of this arithmetic (resources/js/features/documents/
| calculator.ts) is tested against the same fixture, so the editor's live
| totals and the posted totals cannot drift apart. If this fails after a
| deliberate change, regenerate the fixture and change the TypeScript too.
*/
it('reproduces the cases the SPA calculator is tested against', function (): void {
    $path = dirname(__DIR__, 3).'/resources/js/features/documents/calculator.cases.json';
    /** @var list<array{currency: string, discount: int, lines: list<array{quantity: string, unit_price: int, tax_rate_id: int|null, tax_rate: string|null}>, expected: array<string, mixed>}> $cases */
    $cases = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

    expect($cases)->toHaveCount(200);

    foreach ($cases as $index => $case) {
        $lines = array_map(
            fn (array $l): LineInput => new LineInput('x', $l['quantity'], $l['unit_price'], 1, $l['tax_rate_id'], $l['tax_rate']),
            $case['lines'],
        );
        $calc = Calculator::calculate(Currency::of($case['currency']), $lines, $case['discount']);

        expect([
            'subtotal' => $calc->subtotal, 'discount' => $calc->discount, 'tax' => $calc->tax, 'total' => $calc->total,
            'lines' => array_map(fn ($l) => [$l->lineTotal, $l->discount, $l->tax], $calc->lines),
        ])->toBe($case['expected'], "case {$index}");
    }
});
