<?php

declare(strict_types=1);

namespace Tests\Support\Ledger;

use App\Actions\Journal\PostJournalEntry;
use App\Actions\Journal\ReverseJournalEntry;
use App\Models\Account;
use App\Models\JournalEntry as JournalEntryModel;
use App\Tenancy\TenantContext;
use DateTimeImmutable;
use RaviStack\Ledger\Journal\JournalEntry;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * Generates random but legitimate journal entries for the invariant tests,
 * reproducibly from a seed. Every entry goes through the public posting path
 * (PostJournalEntry) — the same one every module uses.
 *
 * Mix: mostly base-currency entries of 2–6 lines; some single-currency EUR
 * entries at a random rate; some FX settlements where a EUR line at one rate
 * is settled in base currency and the difference goes to FX gain/loss.
 */
final class RandomLedger
{
    /** @var list<int> */
    private array $accounts;

    private int $fxAccount;

    private Currency $base;

    public function __construct(public readonly int $seed)
    {
        mt_srand($seed);

        $this->accounts = array_values(Account::query()
            ->where('is_postable', true)
            ->whereDoesntHave('children')
            ->where(fn ($q) => $q->whereNull('subtype')->orWhere('subtype', '!=', 'fx_gain_loss'))
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());

        $this->fxAccount = Account::query()->where('subtype', 'fx_gain_loss')->valueOrFail('id');
        $this->base = new Currency(app(TenantContext::class)->tenant()->base_currency);
    }

    public static function seed(): int
    {
        return (int) (getenv('LEDGER_SEED') ?: random_int(1, 2_000_000_000));
    }

    /**
     * Post $count random entries dated within [$from, $to].
     *
     * @return list<int> ids of the posted entries
     */
    public function post(int $count, string $from = '2026-01-01', string $to = '2026-12-31'): array
    {
        $poster = app(PostJournalEntry::class);
        $ids = [];

        for ($i = 0; $i < $count; $i++) {
            $ids[] = $poster->execute($this->entry($this->date($from, $to)))->id;
        }

        return $ids;
    }

    /**
     * Reverse up to $count randomly chosen, not-yet-reversed posted entries.
     *
     * @param  list<int>  $candidates
     * @return list<int> ids of the reversal entries
     */
    public function reverseSome(array $candidates, int $count, string $on = '2026-12-31'): array
    {
        $reverse = app(ReverseJournalEntry::class);
        $pool = $candidates;
        $reversals = [];

        for ($i = 0; $i < $count && $pool !== []; $i++) {
            $index = mt_rand(0, count($pool) - 1);
            $id = $pool[$index];
            array_splice($pool, $index, 1);

            $original = JournalEntryModel::query()->findOrFail($id);
            $reversals[] = $reverse->execute($original, new DateTimeImmutable($on))->id;
        }

        return $reversals;
    }

    public function entry(DateTimeImmutable $date): JournalEntry
    {
        return match (true) {
            mt_rand(1, 100) <= 10 => $this->fxSettlement($date),
            mt_rand(1, 100) <= 15 => $this->foreignEntry($date),
            default => $this->baseEntry($date),
        };
    }

    private function baseEntry(DateTimeImmutable $date): JournalEntry
    {
        return $this->balancedCredits($date, mt_rand(1, 3), mt_rand(1, 3), Money::of(mt_rand(1, 50_000_000), $this->base));
    }

    private function balancedCredits(DateTimeImmutable $date, int $debitCount, int $creditCount, Money $total): JournalEntry
    {
        // Allocation guarantees each side sums to $total exactly; zero parts
        // are impossible because the ratios are at least 1 and total ≥ count.
        $total = $total->amount < max($debitCount, $creditCount)
            ? Money::of(max($debitCount, $creditCount), $this->base)
            : $total;

        $builder = new JournalEntryBuilder($this->base, $date, "Random entry (seed {$this->seed})");

        foreach ($this->positiveParts($total, $debitCount) as $part) {
            $builder->debit($this->randomAccount(), $part);
        }

        foreach ($this->positiveParts($total, $creditCount) as $part) {
            $builder->credit($this->randomAccount(), $part);
        }

        return $builder->build();
    }

    private function foreignEntry(DateTimeImmutable $date): JournalEntry
    {
        $eur = new Currency('EUR');
        $rate = $this->rate();
        $total = Money::of(mt_rand(100, 10_000_000), $eur);

        $builder = new JournalEntryBuilder($this->base, $date, "Random EUR entry (seed {$this->seed})");

        foreach ($this->positiveParts($total, mt_rand(1, 3)) as $part) {
            $builder->debit($this->randomAccount(), $part, $rate);
        }

        foreach ($this->positiveParts($total, mt_rand(1, 3)) as $part) {
            $builder->credit($this->randomAccount(), $part, $rate);
        }

        return $builder->build();
    }

    /**
     * A EUR receivable booked at one rate, settled in base currency at
     * another; the difference is realised FX gain or loss.
     */
    private function fxSettlement(DateTimeImmutable $date): JournalEntry
    {
        $eur = Money::of(mt_rand(1_000, 10_000_000), 'EUR');
        $bookedAt = $this->rate();
        $settledAt = $this->rate();

        $booked = $bookedAt->convert($eur, $this->base);
        $received = $settledAt->convert($eur, $this->base);
        $difference = $received->subtract($booked);

        $builder = (new JournalEntryBuilder($this->base, $date, "Random FX settlement (seed {$this->seed})"))
            ->debit($this->randomAccount(), $received)
            ->credit($this->randomAccount(), $eur, $bookedAt);

        if ($difference->isPositive()) {
            $builder->credit($this->fxAccount, $difference, null, 'Realised FX gain');
        } elseif ($difference->isNegative()) {
            $builder->debit($this->fxAccount, $difference->negate(), null, 'Realised FX loss');
        }

        return $builder->build();
    }

    /**
     * Split $total into $count random parts, each at least one minor unit,
     * summing to $total exactly.
     *
     * @return list<Money>
     */
    private function positiveParts(Money $total, int $count): array
    {
        $count = min($count, $total->amount);
        $spare = Money::of($total->amount - $count, $total->currency);

        return array_map(
            static fn (Money $part): Money => $part->add(Money::of(1, $total->currency)),
            $spare->allocate(...$this->ratios($count)),
        );
    }

    /**
     * @return list<int>
     */
    private function ratios(int $count): array
    {
        return array_map(static fn (): int => mt_rand(1, 1000), range(1, $count));
    }

    private function rate(): ExchangeRate
    {
        return new ExchangeRate(sprintf('%d.%08d', mt_rand(0, 2), mt_rand(1, 99_999_999)));
    }

    private function randomAccount(): int
    {
        return $this->accounts[mt_rand(0, count($this->accounts) - 1)];
    }

    private function date(string $from, string $to): DateTimeImmutable
    {
        $start = (new DateTimeImmutable($from))->getTimestamp();
        $end = (new DateTimeImmutable($to))->getTimestamp();

        return (new DateTimeImmutable)->setTimestamp(mt_rand($start, $end));
    }
}
