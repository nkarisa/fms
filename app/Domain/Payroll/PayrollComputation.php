<?php

namespace App\Domain\Payroll;

/**
 * The computed result for one employee: gross, the statutory lines (each with a
 * trace), the employee/employer totals and net pay. All amounts are strings.
 */
class PayrollComputation
{
    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function __construct(
        public string $gross,
        public array $lines,
        public string $employeeDeductions,
        public string $employerContributions,
        public string $netPay,
    ) {}
}
