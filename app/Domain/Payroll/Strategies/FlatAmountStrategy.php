<?php

namespace App\Domain\Payroll\Strategies;

use App\Models\StatutoryComponent;

/** A fixed amount regardless of base. */
class FlatAmountStrategy implements StatutoryStrategy
{
    public function compute(string $base, StatutoryComponent $component): string
    {
        return bcadd((string) $component->param('amount', '0'), '0', 2);
    }
}
