<?php

namespace App\Domain\Payroll\Strategies;

use App\Models\StatutoryComponent;

/** rate × base, optionally bounded by a cap (max) and/or floor (min) amount. */
class PercentageStrategy implements StatutoryStrategy
{
    public function compute(string $base, StatutoryComponent $component): string
    {
        $rate = (string) $component->param('rate', '0');
        $amount = bcmul($base, $rate, 2);

        $cap = $component->param('cap');
        if ($cap !== null && bccomp($amount, (string) $cap, 2) > 0) {
            $amount = bcadd((string) $cap, '0', 2);
        }

        $floor = $component->param('floor');
        if ($floor !== null && bccomp($amount, (string) $floor, 2) < 0) {
            $amount = bcadd((string) $floor, '0', 2);
        }

        return $amount;
    }
}
