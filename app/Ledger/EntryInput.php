<?php

declare(strict_types=1);

namespace App\Ledger;

use DateTimeImmutable;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * Turns validated API input for a manual entry (JournalEntryRequest) into a
 * domain JournalEntry. Balance is checked by the domain object, not here.
 */
final class EntryInput
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function toEntry(array $data, Currency $base, ?SourceRef $source = null): JournalEntry
    {
        $builder = (new JournalEntryBuilder($base, new DateTimeImmutable(self::string($data, 'entry_date')), self::string($data, 'description')))
            ->source($source ?? SourceRef::manual())
            ->reference(self::nullableString($data, 'reference'));

        $lines = $data['lines'] ?? [];

        foreach (is_array($lines) ? $lines : [] as $line) {
            if (! is_array($line)) {
                continue;
            }

            $currency = self::nullableString($line, 'currency') ?? $base->code;
            $rate = self::nullableString($line, 'fx_rate');
            $rate = $rate === null ? null : new ExchangeRate($rate);
            $memo = self::nullableString($line, 'memo');
            $accountId = self::int($line, 'account_id');
            $debit = self::int($line, 'debit');

            if ($debit > 0) {
                $builder->debit($accountId, Money::of($debit, $currency), $rate, $memo);
            } else {
                $builder->credit($accountId, Money::of(self::int($line, 'credit'), $currency), $rate, $memo);
            }
        }

        return $builder->build();
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function nullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }
}
