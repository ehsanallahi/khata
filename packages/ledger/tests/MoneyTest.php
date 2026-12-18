<?php

declare(strict_types=1);

use RaviStack\Ledger\Exceptions\CurrencyMismatch;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

describe('Currency', function (): void {
    it('knows minor-unit exponents', function (string $code, int $exponent): void {
        expect((new Currency($code))->exponent)->toBe($exponent);
    })->with([['USD', 2], ['PKR', 2], ['EUR', 2], ['JPY', 0], ['KWD', 3]]);

    it('rejects anything but three upper-case letters', function (string $code): void {
        new Currency($code);
    })->throws(InvalidArgumentException::class)->with(['usd', 'US', 'USDT', '', '12A']);
});

describe('Money', function (): void {
    it('adds and subtracts in minor units', function (): void {
        $a = Money::of(1050, 'USD');
        $b = Money::of(275, 'USD');

        expect($a->add($b)->amount)->toBe(1325)
            ->and($a->subtract($b)->amount)->toBe(775)
            ->and($b->subtract($a)->amount)->toBe(-775);
    });

    it('is immutable', function (): void {
        $a = Money::of(100, 'USD');
        $a->add(Money::of(1, 'USD'));

        expect($a->amount)->toBe(100);
    });

    it('refuses arithmetic across currencies', function (): void {
        Money::of(100, 'USD')->add(Money::of(100, 'EUR'));
    })->throws(CurrencyMismatch::class);

    it('refuses to overflow into a float', function (): void {
        Money::of(PHP_INT_MAX, 'USD')->add(Money::of(1, 'USD'));
    })->throws(OverflowException::class);

    it('multiplies by exact decimals, rounding half away from zero', function (int $amount, string $factor, int $expected): void {
        expect(Money::of($amount, 'USD')->multiply($factor)->amount)->toBe($expected);
    })->with([
        'whole' => [1000, '3', 3000],
        'exact' => [1000, '0.175', 175],
        'half rounds up' => [5, '0.5', 3],          // 2.5 → 3
        'below half rounds down' => [4, '0.6', 2],   // 2.4 → 2
        'negative half rounds away' => [-5, '0.5', -3],
        'tiny rate' => [333, '0.00000001', 0],
    ]);

    it('rejects a float-looking factor', function (): void {
        Money::of(100, 'USD')->multiply('1e3');
    })->throws(InvalidArgumentException::class);

    it('compares within one currency', function (): void {
        $five = Money::of(500, 'USD');
        $six = Money::of(600, 'USD');

        expect($six->greaterThan($five))->toBeTrue()
            ->and($five->lessThan($six))->toBeTrue()
            ->and($five->compare(Money::of(500, 'USD')))->toBe(0)
            ->and($five->equals(Money::of(500, 'EUR')))->toBeFalse();
    });

    it('renders an exact decimal string in major units', function (int $amount, string $currency, string $expected): void {
        expect(Money::of($amount, $currency)->toDecimalString())->toBe($expected);
    })->with([
        [125000, 'USD', '1250.00'],
        [5, 'USD', '0.05'],
        [-5, 'USD', '-0.05'],
        [1234, 'JPY', '1234'],
        [1, 'KWD', '0.001'],
        [0, 'USD', '0.00'],
    ]);
});

describe('Money::allocate', function (): void {
    it('splits evenly when it can', function (): void {
        $parts = Money::of(900, 'USD')->allocate(1, 1, 1);

        expect(array_map(fn (Money $m) => $m->amount, $parts))->toBe([300, 300, 300]);
    });

    it('gives leftover units to the largest remainders, then by position', function (): void {
        $parts = Money::of(100, 'USD')->allocate(1, 1, 1);

        expect(array_map(fn (Money $m) => $m->amount, $parts))->toBe([34, 33, 33]);
    });

    it('allocates by weighted ratios', function (): void {
        // 70/30 of 1001: exact 700.7 / 300.3 → floor 700 / 300, one unit left,
        // largest remainder is the first part.
        $parts = Money::of(1001, 'USD')->allocate(70, 30);

        expect(array_map(fn (Money $m) => $m->amount, $parts))->toBe([701, 300]);
    });

    it('allocates negative amounts symmetrically', function (): void {
        $parts = Money::of(-100, 'USD')->allocate(1, 1, 1);

        expect(array_map(fn (Money $m) => $m->amount, $parts))->toBe([-34, -33, -33]);
    });

    it('gives a zero ratio nothing', function (): void {
        $parts = Money::of(100, 'USD')->allocate(0, 1, 0);

        expect(array_map(fn (Money $m) => $m->amount, $parts))->toBe([0, 100, 0]);
    });

    it('handles ratios large enough to overflow a naive product', function (): void {
        $parts = Money::of(PHP_INT_MAX, 'USD')->allocate(PHP_INT_MAX, PHP_INT_MAX);

        expect($parts[0]->add($parts[1])->amount)->toBe(PHP_INT_MAX);
    });

    it('rejects all-zero or negative ratios', function (array $ratios): void {
        Money::of(100, 'USD')->allocate(...$ratios);
    })->throws(InvalidArgumentException::class)->with([[[0, 0]], [[1, -1]], [[]]]);
});
