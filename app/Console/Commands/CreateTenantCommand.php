<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tenants\SetUpTenant;
use App\Models\User;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Creates a company with the default chart of accounts and its current
 * fiscal year open, owned by a new or existing user. There is no sign-up
 * screen, so this is how a live install gets its first company.
 *
 * Asks for anything not given as an option. The password is only ever
 * asked for, never taken as an option, so it stays out of shell history.
 * Run with --no-interaction, a new owner gets a generated password, printed once.
 */
final class CreateTenantCommand extends Command
{
    protected $signature = 'tenant:create
        {name? : Company name}
        {--currency= : Base currency, an ISO 4217 code such as USD}
        {--fiscal-start= : Month the fiscal year starts, 1 to 12}
        {--timezone= : Timezone, such as Asia/Karachi}
        {--owner-email= : Owner\'s email; an existing user is reused}
        {--owner-name= : Owner\'s name, for a new user}';

    protected $description = 'Create a company and its owner';

    private const int MIN_PASSWORD = 12;

    public function handle(SetUpTenant $setUp): int
    {
        $input = [
            'name' => $this->argument('name') ?? $this->ask('Company name'),
            'currency' => Str::upper((string) ($this->option('currency') ?? $this->ask('Base currency (ISO 4217)', 'USD'))),
            'fiscal_start' => $this->option('fiscal-start') ?? $this->ask('Month the fiscal year starts (1-12)', '1'),
            'timezone' => $this->option('timezone') ?? $this->ask('Timezone', 'UTC'),
            'owner_email' => Str::lower(trim((string) ($this->option('owner-email') ?? $this->ask('Owner\'s email')))),
        ];

        if (! $this->valid($input, [
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'fiscal_start' => ['required', 'integer', 'between:1,12'],
            'timezone' => ['required', 'in:'.implode(',', DateTimeZone::listIdentifiers())],
            'owner_email' => ['required', 'email', 'max:255'],
        ])) {
            return self::FAILURE;
        }

        $ownerName = null;
        $password = null;
        $generated = false;

        if (! User::query()->where('email', $input['owner_email'])->exists()) {
            $ownerName = $this->option('owner-name') ?? $this->ask('Owner\'s name');

            if ($this->input->isInteractive()) {
                $password = (string) $this->secret('Owner\'s password (at least '.self::MIN_PASSWORD.' characters)');

                if ($password !== (string) $this->secret('Repeat the password')) {
                    $this->error('The passwords do not match.');

                    return self::FAILURE;
                }
            } else {
                $password = Str::password(20);
                $generated = true;
            }

            if (! $this->valid(['owner_name' => $ownerName, 'password' => $password], [
                'owner_name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:'.self::MIN_PASSWORD],
            ])) {
                return self::FAILURE;
            }
        }

        $result = $setUp->execute(
            (string) $input['name'],
            $input['currency'],
            (int) $input['fiscal_start'],
            (string) $input['timezone'],
            $input['owner_email'],
            $ownerName === null ? null : (string) $ownerName,
            $password,
        );

        $this->info("Created {$result['tenant']->name} ({$result['tenant']->base_currency}), id {$result['tenant']->id}.");
        $this->line($result['owner_created']
            ? "Owner: new user {$result['owner']->email}."
            : "Owner: existing user {$result['owner']->email}.");

        if ($generated) {
            $this->warn("Generated password, shown once: {$password}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<string>>  $rules
     */
    private function valid(array $data, array $rules): bool
    {
        $validator = Validator::make($data, $rules);

        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return $validator->passes();
    }
}
