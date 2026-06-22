<?php

namespace App\Domain\Assets;

use App\Models\Asset;

/**
 * Straight-line: (cost − residual) / useful life, in equal monthly charges,
 * capped so accumulated depreciation never exceeds the depreciable base.
 */
class StraightLineDepreciation implements DepreciationMethod
{
    public function chargeFor(Asset $asset): string
    {
        $months = (int) $asset->useful_life_months;
        if ($months <= 0) {
            return '0.00';
        }

        $monthly = bcdiv($asset->depreciableBase(), (string) $months, 2);

        return $this->capped($monthly, $asset);
    }

    private function capped(string $charge, Asset $asset): string
    {
        $remaining = bcsub($asset->depreciableBase(), (string) $asset->accumulated_depreciation, 2);

        if (bccomp($remaining, '0', 2) <= 0) {
            return '0.00';
        }

        return bccomp($charge, $remaining, 2) > 0 ? $remaining : $charge;
    }
}
