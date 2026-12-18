<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Money;

use InvalidArgumentException;

/**
 * An ISO 4217 currency code and the number of minor-unit digits it uses.
 */
final readonly class Currency
{
    /**
     * Currencies whose minor unit is not 1/100. Everything else uses 2.
     */
    private const array EXPONENTS = [
        // No minor unit.
        'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'ISK' => 0, 'JPY' => 0,
        'KMF' => 0, 'KRW' => 0, 'PYG' => 0, 'RWF' => 0, 'UGX' => 0, 'UYI' => 0,
        'VND' => 0, 'VUV' => 0, 'XAF' => 0, 'XOF' => 0, 'XPF' => 0,
        // Thousandths.
        'BHD' => 3, 'IQD' => 3, 'JOD' => 3, 'KWD' => 3, 'LYD' => 3, 'OMR' => 3, 'TND' => 3,
    ];

    public string $code;

    public int $exponent;

    public function __construct(string $code)
    {
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not an ISO 4217 currency code.', $code));
        }

        $this->code = $code;
        $this->exponent = self::EXPONENTS[$code] ?? 2;
    }

    public static function of(self|string $currency): self
    {
        return $currency instanceof self ? $currency : new self($currency);
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
