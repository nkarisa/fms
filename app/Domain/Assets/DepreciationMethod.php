<?php

namespace App\Domain\Assets;

use App\Models\Asset;

/**
 * Computes the depreciation charge for a single (monthly) period given the
 * asset's current state. Implementations must never over-depreciate: an asset
 * cannot fall below its residual value.
 */
interface DepreciationMethod
{
    public function chargeFor(Asset $asset): string;
}
