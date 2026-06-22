<?php

namespace App\Domain\Payroll\Strategies;

use App\Models\StatutoryComponent;

/**
 * Computes the gross amount of a statutory component from its (already resolved)
 * base. Relief and rounding are applied by the pipeline runner, not here.
 *
 * These strategy classes are the ONLY payroll calculation logic in code; every
 * country is expressed as data (FR-PAY-3a).
 */
interface StatutoryStrategy
{
    public function compute(string $base, StatutoryComponent $component): string;
}
