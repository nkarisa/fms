<?php

namespace App\Domain\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\StatutoryReturnDefinition;

/**
 * Generates a statutory return for a payroll run from a (country-configurable)
 * definition. Each column maps to a payroll source: an employee field, a payslip
 * total, or a statutory component amount ("component:code").
 */
class GenerateStatutoryReturn
{
    /**
     * @return array{code: string, name: string, format: string, columns: array<int, string>, rows: array<int, array<int, string>>}
     */
    public function handle(PayrollRun $run, StatutoryReturnDefinition $definition): array
    {
        $columns = $definition->columns;
        $rows = [];

        $payslips = $run->payslips()->with(['employee', 'lines'])->get();

        foreach ($payslips as $payslip) {
            $row = [];
            foreach ($columns as $column) {
                $row[] = $this->resolve($payslip, (string) $column['source']);
            }
            $rows[] = $row;
        }

        return [
            'code' => $definition->code,
            'name' => $definition->name,
            'format' => $definition->output_format,
            'columns' => array_map(fn ($c) => (string) $c['label'], $columns),
            'rows' => $rows,
        ];
    }

    private function resolve(Payslip $payslip, string $source): string
    {
        if (str_starts_with($source, 'component:')) {
            $code = substr($source, strlen('component:'));
            $line = $payslip->lines->firstWhere('code', $code);

            return (string) ($line?->amount ?? '0.00');
        }

        return match ($source) {
            'employee.code' => (string) $payslip->employee->code,
            'employee.name' => $payslip->employee->fullName(),
            'payslip.gross' => (string) $payslip->gross,
            'payslip.net_pay' => (string) $payslip->net_pay,
            'payslip.total_employee_deductions' => (string) $payslip->total_employee_deductions,
            default => '',
        };
    }
}
