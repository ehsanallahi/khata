<?php

declare(strict_types=1);

use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Exceptions\CurrencyMismatch;
use RaviStack\Ledger\Exceptions\InvalidEntry;
use RaviStack\Ledger\Exceptions\InvalidLine;
use RaviStack\Ledger\Exceptions\TooFewLines;
use RaviStack\Ledger\Exceptions\UnbalancedEntry;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\JournalLine;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/*
| SRS §3 invariant 1, at the domain-object level: an unbalanced entry cannot
| be constructed.
*/

function usd(int $minor): Money
{
    return Money::of($minor, 'USD');
}

function entryOf(array $lines, string $base = 'USD'): JournalEntry
{
    return new JournalEntry(new Currency($base), new DateTimeImmutable('2026-07-15'), 'Test entry', $lines, SourceRef::manual());
}

describe('JournalLine', function (): void {
    it('has exactly one positive side by construction', function (): void {
        $line = JournalLine::debit(1, usd(500));

        expect($line->side)->toBe(Side::Debit)
            ->and($line->amount->amount)->toBe(500)
            ->and($line->mirrored()->side)->toBe(Side::Credit);
    });

    it('rejects zero and negative amounts', function (int $amount): void {
        JournalLine::debit(1, usd($amount));
    })->throws(InvalidLine::class)->with([0, -1]);

    it('rejects a base-currency line with a rate other than 1', function (): void {
        new JournalLine(1, Side::Debit, usd(100), usd(100), new ExchangeRate('1.1'));
    })->throws(InvalidLine::class);

    it('converts a foreign line at its rate', function (): void {
        $line = JournalLine::foreign(1, Side::Debit, Money::of(10_000, 'EUR'), new ExchangeRate('1.085'), new Currency('USD'));

        expect($line->baseAmount->equals(usd(10_850)))->toBeTrue();
    });

    it('converts across different minor-unit exponents', function (): void {
        // ¥10,000 at 0.0067 USD per yen = $67.00 = 6700 cents.
        $line = JournalLine::foreign(1, Side::Debit, Money::of(10_000, 'JPY'), new ExchangeRate('0.0067'), new Currency('USD'));

        expect($line->baseAmount->amount)->toBe(6_700);
    });

    it('allows a foreign base amount one minor unit off the rounded conversion, no more', function (): void {
        $eur = Money::of(10_000, 'EUR');
        $rate = new ExchangeRate('1.085');

        new JournalLine(1, Side::Debit, $eur, usd(10_851), $rate);
        new JournalLine(1, Side::Debit, $eur, usd(10_849), $rate);

        expect(fn () => new JournalLine(1, Side::Debit, $eur, usd(10_852), $rate))->toThrow(InvalidLine::class);
    });
});

describe('JournalEntry', function (): void {
    it('accepts a balanced entry', function (): void {
        $entry = entryOf([JournalLine::debit(1, usd(1000)), JournalLine::credit(2, usd(1000))]);

        expect($entry->totalDebits()->equals($entry->totalCredits()))->toBeTrue();
    });

    it('refuses an unbalanced entry', function (): void {
        entryOf([JournalLine::debit(1, usd(1000)), JournalLine::credit(2, usd(999))]);
    })->throws(UnbalancedEntry::class);

    it('refuses fewer than two lines', function (array $lines): void {
        entryOf($lines);
    })->throws(TooFewLines::class)->with([[[]], [[JournalLine::debit(1, usd(1))]]]);

    it('refuses an empty description', function (): void {
        new JournalEntry(new Currency('USD'), new DateTimeImmutable('2026-07-15'), '  ', [
            JournalLine::debit(1, usd(1)), JournalLine::credit(2, usd(1)),
        ], SourceRef::manual());
    })->throws(InvalidEntry::class);

    it('refuses a line whose base amount is not in the base currency', function (): void {
        entryOf([JournalLine::debit(1, Money::of(100, 'EUR')), JournalLine::credit(2, Money::of(100, 'EUR'))]);
    })->throws(CurrencyMismatch::class);

    it('requires a single-currency foreign entry to balance in that currency too', function (): void {
        $rate = new ExchangeRate('1');
        $base = new Currency('USD');

        // Base amounts balance (rate 1), but €100 debit vs €101 credit does not.
        // The ±1 tolerance on base amounts is exactly what makes this possible.
        entryOf([
            new JournalLine(1, Side::Debit, Money::of(100, 'EUR'), usd(100), $rate),
            new JournalLine(2, Side::Credit, Money::of(101, 'EUR'), usd(100), $rate),
        ]);
    })->throws(UnbalancedEntry::class);

    it('accepts a mixed-currency entry that balances in base currency', function (): void {
        // Settle a €1,000 receivable booked at 1.08 with $1,100 received at 1.10:
        // the $20 difference is a realised FX gain.
        $base = new Currency('USD');
        $entry = entryOf([
            JournalLine::debit(1, usd(110_000)),
            JournalLine::foreign(2, Side::Credit, Money::of(100_000, 'EUR'), new ExchangeRate('1.08'), $base),
            JournalLine::credit(3, usd(2_000), 'Realised FX gain'),
        ]);

        expect($entry->totalDebits()->amount)->toBe(110_000)
            ->and($entry->totalCredits()->amount)->toBe(110_000);
    });

    it('refuses a mixed-currency entry that does not balance in base currency', function (): void {
        // Same settlement as above with the FX gain line missing: $1,100 debit
        // against $1,080 of credit. No transaction-currency check can apply,
        // so only the base-currency rule stands between this and the ledger.
        $base = new Currency('USD');

        entryOf([
            JournalLine::debit(1, usd(110_000)),
            JournalLine::foreign(2, Side::Credit, Money::of(100_000, 'EUR'), new ExchangeRate('1.08'), $base),
        ]);
    })->throws(UnbalancedEntry::class, 'base currency');

    it('normalises the date to a calendar day', function (): void {
        $entry = new JournalEntry(new Currency('USD'), new DateTimeImmutable('2026-07-15 23:59:59', new DateTimeZone('Asia/Karachi')), 'x', [
            JournalLine::debit(1, usd(1)), JournalLine::credit(2, usd(1)),
        ], SourceRef::manual());

        expect($entry->date->format('Y-m-d H:i:s'))->toBe('2026-07-15 00:00:00');
    });

    it('builds a reversal that mirrors every line and links back', function (): void {
        $entry = entryOf([JournalLine::debit(1, usd(700)), JournalLine::credit(2, usd(700))]);

        $reversal = $entry->reversal(41, new DateTimeImmutable('2026-08-01'));

        expect($reversal->reversesEntryId)->toBe(41)
            ->and($reversal->lines[0]->side)->toBe(Side::Credit)
            ->and($reversal->lines[1]->side)->toBe(Side::Debit)
            ->and($reversal->date->format('Y-m-d'))->toBe('2026-08-01')
            ->and($reversal->description)->toContain('Reversal of entry 41');
    });
});

describe('JournalEntryBuilder', function (): void {
    it('keeps a foreign entry balanced in base where per-line rounding would not', function (): void {
        // €1 + €1 at 1.115 → $1.115 + $1.115, each rounding to $1.12 = $2.24,
        // against €2 → $2.23. Converting per line would be a cent out.
        $rate = new ExchangeRate('1.115');

        $entry = (new JournalEntryBuilder(new Currency('USD'), new DateTimeImmutable('2026-07-15'), 'FX'))
            ->debit(1, Money::of(200, 'EUR'), $rate)
            ->credit(2, Money::of(100, 'EUR'), $rate)
            ->credit(3, Money::of(100, 'EUR'), $rate)
            ->build();

        expect($entry->totalDebits()->amount)->toBe(223)
            ->and($entry->totalCredits()->amount)->toBe(223);
    });

    it('requires a rate for foreign lines and forbids one for base lines', function (): void {
        $builder = new JournalEntryBuilder(new Currency('USD'), new DateTimeImmutable('2026-07-15'), 'x');

        expect(fn () => $builder->debit(1, Money::of(100, 'EUR')))->toThrow(InvalidLine::class)
            ->and(fn () => $builder->debit(1, usd(100), new ExchangeRate('2')))->toThrow(InvalidLine::class);
    });

    it('carries source and reference through', function (): void {
        $entry = (new JournalEntryBuilder(new Currency('USD'), new DateTimeImmutable('2026-07-15'), 'Invoice INV-7'))
            ->source(new SourceRef('invoice', 7))
            ->reference('INV-7')
            ->debit(1, usd(100))
            ->credit(2, usd(100))
            ->build();

        expect((string) $entry->source)->toBe('invoice:7')
            ->and($entry->reference)->toBe('INV-7');
    });
});
