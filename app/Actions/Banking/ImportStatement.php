<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\BankLock;
use App\Banking\Import\ImportHash;
use App\Banking\Import\ImportMapping;
use App\Banking\Import\ParsedRow;
use App\Banking\Import\StatementParser;
use App\Enums\StatementLineStatus;
use App\Exceptions\StatementEmpty;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Support\Actor;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RaviStack\Ledger\Money\Currency;

/**
 * FR-6.1, FR-6.2: import a CSV statement. All or nothing: one bad row
 * rejects the file, naming the rows. Lines already held for the account
 * (same import_hash) are skipped and counted; importing the same file twice
 * adds no lines the second time (SRS §9 invariant 9). The mapping is
 * remembered for the account.
 */
final readonly class ImportStatement
{
    public function __construct(
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $mapping
     */
    public function execute(BankAccount $bank, string $content, string $filename, array $mapping): BankStatement
    {
        try {
            $resolved = ImportMapping::fromArray($mapping);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['mapping' => [$e->getMessage()]]);
        }

        $result = StatementParser::parse($content, $resolved, (new Currency($bank->currency))->exponent);

        if ($result->errors !== []) {
            throw ValidationException::withMessages([
                'file' => array_map(
                    static fn (array $error): string => "Row {$error['row']}: {$error['message']}",
                    array_slice($result->errors, 0, 10),
                ),
            ]);
        }

        if ($result->rows === []) {
            throw new StatementEmpty;
        }

        return DB::transaction(function () use ($bank, $resolved, $result, $filename): BankStatement {
            $locked = BankLock::lock($bank->id);
            $hashes = ImportHash::forRows($result->rows);

            $held = [];
            foreach (array_chunk($hashes, 1000) as $chunk) {
                foreach (BankStatementLine::query()->where('bank_account_id', $locked->id)->whereIn('import_hash', $chunk)->pluck('import_hash') as $hash) {
                    $held[$hash] = true;
                }
            }

            $dates = array_map(static fn (ParsedRow $row): string => $row->date, $result->rows);

            $statement = BankStatement::query()->create([
                'bank_account_id' => $locked->id,
                'imported_at' => CarbonImmutable::now(),
                'filename' => mb_substr($filename, 0, 255),
                'period_start' => min($dates),
                'period_end' => max($dates),
                'closing_balance_minor' => self::closingBalance($result->rows),
                'line_count' => count($result->rows) - count($held),
                'skipped_count' => count($held),
                'imported_by' => Actor::id(),
            ]);

            $now = CarbonImmutable::now();
            $insert = [];
            foreach ($result->rows as $i => $row) {
                if (isset($held[$hashes[$i]])) {
                    continue;
                }
                // A bulk insert fires no model events, so tenant_id is set here.
                $insert[] = [
                    'tenant_id' => $this->context->id(),
                    'bank_statement_id' => $statement->id,
                    'bank_account_id' => $locked->id,
                    'transaction_date' => $row->date,
                    'description' => $row->description,
                    'reference' => $row->reference,
                    'amount_minor' => $row->amount,
                    'running_balance_minor' => $row->balance,
                    'import_hash' => $hashes[$i],
                    'status' => StatementLineStatus::Unmatched->value,
                    'created_at' => $now,
                ];
            }

            foreach (array_chunk($insert, 500) as $chunk) {
                DB::table('bank_statement_lines')->insert($chunk);
            }

            $locked->forceFill(['import_mapping' => $resolved->toArray()])->save();

            $this->audit->record(AuditEvent::Imported, $statement, null, $statement->auditSnapshot());

            return $statement;
        });
    }

    /**
     * The running balance on the latest row. Banks list oldest-first or
     * newest-first; among rows on the latest date, the last one in date
     * order is the last in the file for an ascending file and the first for
     * a descending one.
     *
     * @param  non-empty-list<ParsedRow>  $rows
     */
    private static function closingBalance(array $rows): ?int
    {
        $descending = $rows[0]->date > $rows[count($rows) - 1]->date;
        $ordered = $descending ? array_reverse($rows) : $rows;
        $latest = max(array_map(static fn (ParsedRow $row): string => $row->date, $rows));

        $closing = null;
        foreach ($ordered as $row) {
            if ($row->date === $latest) {
                $closing = $row->balance;
            }
        }

        return $closing;
    }
}
