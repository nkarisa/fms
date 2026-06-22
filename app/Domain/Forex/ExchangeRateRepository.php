<?php

namespace App\Domain\Forex;

use App\Models\Currency;
use App\Models\ExchangeRate;
use RuntimeException;

/**
 * Looks up effective-dated rates (USD base) and converts local-currency amounts
 * to USD. Rates are stored as "1 USD = rate * quote", so USD = local / rate.
 *
 * A missing rate is an error — never silently translate with no/stale data
 * (FR-FX-3c).
 */
class ExchangeRateRepository
{
    /**
     * Latest rate of the given type effective on or before $asOf.
     */
    public function rate(string $quoteCurrency, string $type, string $asOf): string
    {
        if ($quoteCurrency === Currency::BASE) {
            return '1';
        }

        $rate = ExchangeRate::query()
            ->where('base_currency_code', Currency::BASE)
            ->where('quote_currency_code', $quoteCurrency)
            ->where('rate_type', $type)
            ->whereDate('effective_date', '<=', $asOf)
            ->orderByDesc('effective_date')
            ->value('rate');

        if ($rate === null) {
            throw new RuntimeException("No {$type} exchange rate for {$quoteCurrency} on or before {$asOf}.");
        }

        return (string) $rate;
    }

    /**
     * Convert a local-currency amount to USD using the given rate type/date.
     */
    public function toUsd(string $amount, string $quoteCurrency, string $type, string $asOf): string
    {
        $rate = $this->rate($quoteCurrency, $type, $asOf);

        return bcdiv($amount, $rate, 2);
    }

    /**
     * Convert between two currencies via the USD base (cross rate).
     */
    public function convert(string $amount, string $from, string $to, string $type, string $asOf): string
    {
        if ($from === $to) {
            return bcadd($amount, '0', 2);
        }

        $usd = $this->toUsd($amount, $from, $type, $asOf);

        return bcmul($usd, $this->rate($to, $type, $asOf), 2);
    }
}
