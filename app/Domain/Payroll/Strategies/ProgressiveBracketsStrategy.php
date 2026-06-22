<?php

namespace App\Domain\Payroll\Strategies;

use App\Models\StatutoryComponent;

/**
 * Marginal progressive tax (e.g. PAYE): each band's rate applies to the portion
 * of base that falls within it.
 */
class ProgressiveBracketsStrategy implements StatutoryStrategy
{
    public function compute(string $base, StatutoryComponent $component): string
    {
        $tax = '0.00';

        foreach ($component->brackets as $bracket) {
            $lower = (string) $bracket->lower_bound;

            if (bccomp($base, $lower, 2) <= 0) {
                continue; // base hasn't reached this band
            }

            $ceiling = $bracket->upper_bound === null ? $base : (string) $bracket->upper_bound;
            $top = bccomp($base, $ceiling, 2) < 0 ? $base : $ceiling;

            $portion = bcsub($top, $lower, 2);
            if (bccomp($portion, '0', 2) > 0) {
                $tax = bcadd($tax, bcmul($portion, (string) $bracket->rate, 2), 2);
            }
        }

        return $tax;
    }
}
