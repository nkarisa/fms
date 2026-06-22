<?php

namespace App\Domain\Payroll\Strategies;

use App\Models\StatutoryComponent;

/**
 * Social-security style: rate applied to base, but the base is first capped at a
 * ceiling (and optionally floored), e.g. NSSF pensionable-pay limits.
 */
class TieredCapStrategy implements StatutoryStrategy
{
    public function compute(string $base, StatutoryComponent $component): string
    {
        $effectiveBase = $base;

        $ceiling = $component->param('ceiling');
        if ($ceiling !== null && bccomp($effectiveBase, (string) $ceiling, 2) > 0) {
            $effectiveBase = (string) $ceiling;
        }

        $floor = $component->param('floor');
        if ($floor !== null && bccomp($effectiveBase, (string) $floor, 2) < 0) {
            $effectiveBase = (string) $floor;
        }

        return bcmul($effectiveBase, (string) $component->param('rate', '0'), 2);
    }
}
