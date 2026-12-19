<?php

declare(strict_types=1);

use App\Actions\Banking\DeleteStatement;
use App\Actions\Banking\ImportStatement;
use App\Actions\Banking\PreviewStatement;
use App\Actions\Banking\SaveBankRule;
use App\Actions\Banking\SetStatementLineExcluded;
use App\Banking\RuleBook;
use App\Exceptions\StatementEmpty;
use App\Exceptions\StatementInUse;
use App\Models\User;
use Tests\Support\Banking\BankingFixtures;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->bank = SalesFixtures::bank();
});

it('remembers column mappings per bank account and skips overlapping duplicates', function (): void {
    $csv1 = BankingFixtures::csv([
        ['2026-07-01', 'ACME LTD', 'FT01', '100.00', '100.00'],
        ['2026-07-02', 'HOSTING', 'DD02', '-20.00', '80.00'],
    ]);

    $first = app(ImportStatement::class)->execute($this->bank, $csv1, 'first.csv', BankingFixtures::MAPPING);
    expect($first->lines()->count())->toBe(2)
        ->and($this->bank->fresh()?->import_mapping)->toEqual(BankingFixtures::MAPPING);

    $csv2 = BankingFixtures::csv([
        ['2026-07-02', 'HOSTING', 'DD02', '-20.00', '80.00'],
        ['2026-07-03', 'BANK FEE', '', '-5.00', '75.00'],
    ]);

    $preview = app(PreviewStatement::class)->execute($this->bank->fresh(), $csv2, null);
    expect($preview['mapping_source'])->toBe('saved')
        ->and($preview['total'])->toBe(2)
        ->and($preview['duplicates'])->toBe(1);

    $second = app(ImportStatement::class)->execute($this->bank->fresh(), $csv2, 'second.csv', BankingFixtures::MAPPING);
    expect($second->lines()->count())->toBe(1)
        ->and($second->skipped_count)->toBe(1);
});

it('supports split debit/credit columns and rejects empty statements', function (): void {
    $csv = implode("\n", [
        'Date;Details;Money In;Money Out;Balance',
        '01/07/2026;Customer deposit;150,25;;150,25',
        '02/07/2026;Stationery;;12,50;137,75',
    ])."\n";

    $mapping = [
        'delimiter' => ';',
        'header_rows' => 1,
        'date_column' => 0,
        'date_format' => 'd/m/Y',
        'description_columns' => [1],
        'reference_column' => null,
        'amount_mode' => 'split',
        'amount_column' => null,
        'in_column' => 2,
        'out_column' => 3,
        'negate' => false,
        'balance_column' => 4,
        'decimal_separator' => ',',
    ];

    $statement = app(ImportStatement::class)->execute($this->bank, $csv, 'split.csv', $mapping);
    $amounts = $statement->lines()->orderBy('transaction_date')->pluck('amount_minor')->all();
    expect($amounts)->toBe([150_25, -12_50]);

    expect(fn () => app(ImportStatement::class)->execute($this->bank, "Date,Description,Amount\n", 'empty.csv', BankingFixtures::MAPPING))
        ->toThrow(StatementEmpty::class);
});

it('allows deleting an unused statement but refuses one with excluded lines', function (): void {
    $unused = BankingFixtures::import($this->bank, [['2026-07-01', 'TEMP', '', '10.00', '10.00']]);
    app(DeleteStatement::class)->execute($unused);
    expect($unused->fresh())->toBeNull();

    $used = BankingFixtures::import($this->bank, [['2026-07-02', 'CORRECTION', '', '10.00', '20.00']]);
    app(SetStatementLineExcluded::class)->execute(BankingFixtures::line($used), true);

    expect(fn () => app(DeleteStatement::class)->execute($used))->toThrow(StatementInUse::class);
});

it('evaluates bank rules by priority and account scope', function (): void {
    $otherBank = SalesFixtures::foreignBank('EUR');
    $feeAccount = LedgerFixtures::account('5600');
    $miscAccount = LedgerFixtures::account('5800');

    app(SaveBankRule::class)->execute(null, [
        'name' => 'Global fallback',
        'priority' => 10,
        'match_field' => 'description',
        'match_operator' => 'contains',
        'match_value' => 'fee',
        'target_account_id' => $miscAccount,
        'set_description' => 'Misc fee',
    ]);
    $specific = app(SaveBankRule::class)->execute(null, [
        'name' => 'Specific card fee',
        'bank_account_id' => $this->bank->id,
        'priority' => 1,
        'match_field' => 'description',
        'match_operator' => 'starts_with',
        'match_value' => 'monthly fee',
        'target_account_id' => $feeAccount,
        'set_description' => 'Account fee',
    ]);
    app(SaveBankRule::class)->execute(null, [
        'name' => 'Other bank only',
        'bank_account_id' => $otherBank->id,
        'priority' => 0,
        'match_field' => 'description',
        'match_operator' => 'starts_with',
        'match_value' => 'monthly',
        'target_account_id' => $miscAccount,
    ]);

    $statement = BankingFixtures::import($this->bank, [['2026-07-31', 'MONTHLY FEE JULY', '', '-15.00', '-15.00']]);
    $line = BankingFixtures::line($statement);

    $matched = (new RuleBook($this->bank->id))->first($line);
    expect($matched)->not->toBeNull()
        ->and($matched?->id)->toBe($specific->id)
        ->and($matched?->target_account_id)->toBe($feeAccount)
        ->and($matched?->set_description)->toBe('Account fee');
});
