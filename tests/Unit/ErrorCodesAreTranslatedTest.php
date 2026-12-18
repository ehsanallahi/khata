<?php

declare(strict_types=1);

/*
| SRS §8: errors from the API map by code to a specific message. Every stable
| code the API can return must have an entry in the SPA's strings, so adding
| a code without a message fails here.
*/

it('has an SPA message for every domain-rule code the API can return', function (): void {
    $root = dirname(__DIR__, 2);
    $sources = array_merge(
        glob($root.'/packages/ledger/src/Exceptions/*.php') ?: [],
        glob($root.'/app/Tenancy/Exceptions/*.php') ?: [],
        glob($root.'/app/Exceptions/*.php') ?: [],
    );

    $codes = [];
    foreach ($sources as $file) {
        if (preg_match("/function errorCode\\(\\): string\\s*\\{\\s*return '([a-z_]+)';/", (string) file_get_contents($file), $m) === 1) {
            $codes[] = $m[1];
        }
    }

    $strings = (string) file_get_contents($root.'/resources/js/i18n/en.ts');
    $missing = array_values(array_filter($codes, fn (string $code): bool => ! str_contains($strings, "'errors.code.{$code}'")));

    expect($codes)->not->toBeEmpty()
        ->and($missing)->toBe([], 'Add these to resources/js/i18n/en.ts');
});
