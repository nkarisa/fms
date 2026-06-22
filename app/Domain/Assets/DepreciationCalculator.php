<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use InvalidArgumentException;

/**
 * Resolves the depreciation strategy for an asset and returns its monthly charge.
 */
class DepreciationCalculator
{
    public function chargeFor(Asset $asset): string
    {
        return $this->methodFor($asset)->chargeFor($asset);
    }

    private function methodFor(Asset $asset): DepreciationMethod
    {
        return match ($asset->depreciation_method) {
            Asset::METHOD_STRAIGHT_LINE => new StraightLineDepreciation,
            Asset::METHOD_REDUCING_BALANCE => new ReducingBalanceDepreciation,
            default => throw new InvalidArgumentException("Unknown depreciation method [{$asset->depreciation_method}]."),
        };
    }
}
