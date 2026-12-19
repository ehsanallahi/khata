<?php

declare(strict_types=1);

namespace App\Documents;

use App\Exceptions\InvalidDiscount;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * Works out a document's totals (FR-3.1, FR-3.2). Pure: no database.
 *
 *  1. Each line total is quantity × unit price, rounded half up to a minor
 *     unit.
 *  2. The invoice-level discount comes off before tax. It is split across
 *     lines in proportion to their totals with Money::allocate, so the
 *     shares add up to the discount exactly.
 *  3. Tax is worked out once per tax rate, on the discounted total of that
 *     rate's lines, rounded half up, then split back across those lines with
 *     Money::allocate. Rounding happens once per rate, not once per line, so
 *     ten lines at 17.5 % cannot drift a cent from 17.5 % of their sum.
 */
final class Calculator
{
    /**
     * @param  list<LineInput>  $lines
     */
    public static function calculate(Currency $currency, array $lines, int $discount = 0): Calculation
    {
        $totals = array_map(
            static fn (LineInput $line): int => Money::of($line->unitPrice, $currency)->multiply($line->quantity)->amount,
            $lines,
        );
        $subtotal = array_sum($totals);

        if ($discount < 0 || $discount > $subtotal) {
            throw new InvalidDiscount;
        }

        $discounts = self::split($currency, $discount, $totals);
        $nets = array_map(static fn (int $total, int $share): int => $total - $share, $totals, $discounts);

        $taxes = array_fill(0, count($lines), 0);
        foreach (self::groupByRate($lines) as $indexes) {
            $rate = (string) $lines[$indexes[0]]->taxRate;
            $groupNets = array_map(static fn (int $i): int => $nets[$i], $indexes);

            $tax = Money::of(array_sum($groupNets), $currency)->multiply(bcdiv($rate, '100', 6))->amount;

            foreach (self::split($currency, $tax, $groupNets) as $position => $share) {
                $taxes[$indexes[$position]] = $share;
            }
        }

        $calculated = [];
        foreach ($lines as $i => $line) {
            $calculated[] = new CalculatedLine($line, $totals[$i], $discounts[$i], $taxes[$i]);
        }

        $tax = array_sum($taxes);

        return new Calculation($calculated, $subtotal, $discount, $tax, $subtotal - $discount + $tax);
    }

    /**
     * Split $amount across $weights exactly. All-zero weights can only carry
     * a zero amount (the discount check above guarantees it).
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    private static function split(Currency $currency, int $amount, array $weights): array
    {
        if ($amount === 0 || array_sum($weights) === 0) {
            return array_fill(0, count($weights), 0);
        }

        return array_map(
            static fn (Money $part): int => $part->amount,
            Money::of($amount, $currency)->allocate(...$weights),
        );
    }

    /**
     * Line indexes grouped by tax rate id; untaxed lines are left out.
     *
     * @param  list<LineInput>  $lines
     * @return list<list<int>>
     */
    private static function groupByRate(array $lines): array
    {
        $groups = [];
        foreach ($lines as $i => $line) {
            if ($line->taxRateId !== null) {
                $groups[$line->taxRateId][] = $i;
            }
        }

        return array_values($groups);
    }
}
