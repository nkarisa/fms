<?php

namespace App\Domain\Assets;

use App\Models\Asset;

/**
 * Reducing-balance: net book value × (annual rate / 12) each month, capped so
 * NBV never drops below the residual value.
 */
class ReducingBalanceDepreciation implements DepreciationMethod
{
    public function chargeFor(Asset $asset): string
    {
        $rate = (string) ($asset->reducing_balance_rate ?? '0');
        if (bccomp($rate, '0', 6) <= 0) {
            return '0.00';
        }

        $nbv = $asset->netBookValue();
        $monthly = bcdiv(bcmul($nbv, $rate, 6), '12', 2);

        // Never depreciate below residual value.
        $maxCharge = bcsub($nbv, (string) $asset->residual_value, 2);
        if (bccomp($maxCharge, '0', 2) <= 0) {
            return '0.00';
        }

        return bccomp($monthly, $maxCharge, 2) > 0 ? $maxCharge : $monthly;
    }
}
