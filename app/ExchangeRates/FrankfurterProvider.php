<?php

declare(strict_types=1);

namespace App\ExchangeRates;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * European Central Bank reference rates through the Frankfurter API: free,
 * no key, published on ECB working days. A weekend or holiday answers with
 * the last working day's rate and date.
 */
final readonly class FrankfurterProvider implements RateProvider
{
    public function __construct(private string $url) {}

    public function rate(string $base, string $quote, CarbonImmutable $date): ?FetchedRate
    {
        $response = Http::baseUrl($this->url)
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 500, throw: false)
            ->get('/'.$date->format('Y-m-d'), ['from' => $base, 'to' => $quote]);

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException("Rate source answered {$response->status()} for {$base}/{$quote}.");
        }

        $rate = $response->json("rates.{$quote}");
        $published = $response->json('date');

        if ((! is_float($rate) && ! is_int($rate) && ! is_string($rate)) || ! is_string($published)) {
            return null;
        }

        // JSON numbers arrive as floats; format once to the 8 places a rate keeps.
        return new FetchedRate(number_format((float) $rate, 8, '.', ''), CarbonImmutable::parse($published));
    }
}
