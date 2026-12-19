<?php

declare(strict_types=1);

namespace App\Documents;

use App\Support\DocumentSequences;
use App\Tenancy\TenantContext;

/**
 * Gapless, per-tenant document numbers with a configurable prefix (FR-3.1).
 * Numbers are taken inside the transaction that posts the document, so a
 * failed posting gives its number back.
 */
final readonly class DocumentNumbers
{
    /** Prefixes used until a tenant sets its own in settings.numbering. */
    public const array DEFAULT_PREFIXES = [
        'invoice' => 'INV-',
        'credit_note' => 'CN-',
        'bill' => 'BILL-',
        'expense' => 'EXP-',
        'payment' => 'PAY-',
    ];

    public function __construct(
        private DocumentSequences $sequences,
        private TenantContext $context,
    ) {}

    public function next(string $sequence): string
    {
        return $this->prefix($sequence).str_pad((string) $this->sequences->next($sequence), 5, '0', STR_PAD_LEFT);
    }

    public function prefix(string $sequence): string
    {
        $settings = $this->context->tenant()->settings;
        $custom = is_array($settings['numbering'] ?? null) ? ($settings['numbering'][$sequence] ?? null) : null;

        return is_string($custom) ? $custom : (self::DEFAULT_PREFIXES[$sequence] ?? '');
    }
}
