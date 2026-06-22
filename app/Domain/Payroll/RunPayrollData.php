<?php

namespace App\Domain\Payroll;

use App\Models\Entity;

/**
 * Input for a payroll run. Statutory components carry their own liability/expense
 * accounts; the run supplies the gross salaries expense and net-pay payable
 * control accounts.
 */
class RunPayrollData
{
    public function __construct(
        public Entity $entity,
        public string $periodDate,
        public int $salariesExpenseAccountId,
        public int $netPayPayableAccountId,
        public ?int $userId = null,
    ) {}
}
