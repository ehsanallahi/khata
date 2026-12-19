<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

use App\Banking\LedgerLines;
use App\Models\BankRule;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Support\MoneyFormatter;
use Illuminate\Support\Collection;
use RaviStack\Ledger\Money\Money;

/**
 * Shapes shared by the banking resources. A journal line is shown as the
 * workspace's right-hand column shows it; amounts are signed in the bank's
 * currency, positive for money in.
 */
trait PresentsBanking
{
    /**
     * @return array{amount: int, currency: string, formatted: string}
     */
    protected static function money(int $amount, string $currency): array
    {
        return MoneyFormatter::toArray(Money::of($amount, $currency));
    }

    /**
     * @param  JournalLine  $line  loaded through LedgerLines::base()
     * @return array<string, mixed>
     */
    protected static function journalLine(JournalLine $line, string $currency): array
    {
        $attributes = $line->getAttributes();

        return [
            'id' => $line->id,
            'entry_id' => $line->journal_entry_id,
            'entry_number' => isset($attributes['entry_number']) ? (int) $attributes['entry_number'] : null,
            'date' => LedgerLines::date($line),
            'description' => $attributes['description'] ?? '',
            'reference' => $attributes['reference'] ?? null,
            'memo' => $line->memo,
            'source' => ['type' => $attributes['source_type'] ?? 'manual', 'id' => isset($attributes['source_id']) ? (int) $attributes['source_id'] : null],
            'amount' => self::money(LedgerLines::amount($line), $currency),
        ];
    }

    /**
     * @param  Collection<int, JournalLine>  $journalLines  keyed by id
     * @return array<string, mixed>
     */
    protected static function statementLine(BankStatementLine $line, string $currency, Collection $journalLines, ?BankRule $proposal = null): array
    {
        return [
            'id' => $line->id,
            'statement_id' => $line->bank_statement_id,
            'date' => $line->transaction_date->format('Y-m-d'),
            'description' => $line->description,
            'reference' => $line->reference,
            'amount' => self::money($line->amount_minor, $currency),
            'running_balance' => $line->running_balance_minor === null ? null : self::money($line->running_balance_minor, $currency),
            'status' => $line->status->value,
            'reconciliation_id' => $line->reconciliation_id,
            'matches' => $line->activeMatches
                ->map(static fn ($match) => $journalLines->get($match->journal_line_id))
                ->filter()
                ->map(static fn (JournalLine $journalLine): array => self::journalLine($journalLine, $currency))
                ->values()
                ->all(),
            'proposal' => $proposal === null ? null : [
                'rule_id' => $proposal->id,
                'rule_name' => $proposal->name,
                'account' => $proposal->targetAccount === null ? null : [
                    'id' => $proposal->targetAccount->id,
                    'code' => $proposal->targetAccount->code,
                    'name' => $proposal->targetAccount->name,
                ],
                'description' => $proposal->set_description ?: $line->description,
            ],
        ];
    }
}
