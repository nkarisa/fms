<?php

namespace App\Domain\Payroll;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\PayslipLine;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Computes payroll for every active employee in an entity for a period, writes
 * payslips (with computation traces), and posts ONE gated journal: salaries
 * expense and employer contributions as costs, statutory payables and net pay as
 * liabilities. Idempotent per entity/period.
 */
class RunPayroll
{
    public function __construct(
        private PayrollEngine $engine,
        private PostJournal $postJournal,
    ) {}

    public function handle(RunPayrollData $data): PayrollRun
    {
        if (PayrollRun::where('entity_id', $data->entity->id)->whereDate('period_date', $data->periodDate)->exists()) {
            throw new RuntimeException('Payroll for this period has already been run.');
        }

        $employees = Employee::where('entity_id', $data->entity->id)
            ->where('status', Employee::STATUS_ACTIVE)
            ->get();

        if ($employees->isEmpty()) {
            throw new RuntimeException('No active employees to run.');
        }

        $currency = $data->entity->transacting_currency_code ?? $data->entity->organisation->base_currency_code;

        return DB::transaction(function () use ($data, $employees, $currency) {
            $run = PayrollRun::create([
                'entity_id' => $data->entity->id,
                'period_date' => $data->periodDate,
                'status' => PayrollRun::STATUS_COMPUTED,
                'currency_code' => $currency,
                'created_by' => $data->userId,
            ]);

            $net = [];            // account id => signed net (debit positive)
            $totals = ['gross' => '0.00', 'employee' => '0.00', 'employer' => '0.00', 'net' => '0.00'];

            foreach ($employees as $employee) {
                $this->processEmployee($employee, $run, $data, $net, $totals);
            }

            $run->update([
                'total_gross' => $totals['gross'],
                'total_employee_deductions' => $totals['employee'],
                'total_employer_contributions' => $totals['employer'],
                'total_net_pay' => $totals['net'],
            ]);

            $journal = $this->postJournal->draft(new PostJournalData(
                entity: $data->entity,
                journalDate: $data->periodDate,
                type: 'payroll',
                description: 'Payroll '.$data->periodDate,
                userId: $data->userId,
                lines: $this->journalLines($net),
            ));
            $run->update(['journal_id' => $journal->id]);

            return $run->load('payslips.lines');
        });
    }

    /**
     * @param  array<int, string>  $net
     * @param  array<string, string>  $totals
     */
    private function processEmployee(Employee $employee, PayrollRun $run, RunPayrollData $data, array &$net, array &$totals): void
    {
        $jurisdiction = $employee->resolveJurisdiction();
        $profile = $jurisdiction?->profileEffectiveOn($data->periodDate);
        if (! $profile) {
            throw new RuntimeException("No statutory profile for employee {$employee->code} on {$data->periodDate}.");
        }

        $result = $this->engine->compute($profile, (string) $employee->gross_salary);

        $payslip = $run->payslips()->create([
            'employee_id' => $employee->id,
            'statutory_profile_id' => $profile->id,
            'currency_code' => $run->currency_code,
            'gross' => $result->gross,
            'total_employee_deductions' => $result->employeeDeductions,
            'total_employer_contributions' => $result->employerContributions,
            'net_pay' => $result->netPay,
        ]);

        $payslip->lines()->create([
            'type' => PayslipLine::TYPE_EARNING,
            'label' => 'Gross pay',
            'amount' => $result->gross,
        ]);
        foreach ($result->lines as $line) {
            $payslip->lines()->create($line);
        }
        $payslip->lines()->create([
            'type' => PayslipLine::TYPE_NET,
            'label' => 'Net pay',
            'amount' => $result->netPay,
        ]);

        // Salaries expense (gross) and net pay payable.
        $this->add($net, $data->salariesExpenseAccountId, $result->gross);            // Dr
        $this->add($net, $data->netPayPayableAccountId, '-'.$result->netPay);          // Cr

        // Statutory postings per component account.
        foreach ($profile->components as $component) {
            $line = collect($result->lines)->firstWhere('code', $component->code);
            if ($line === null) {
                continue;
            }
            $amount = (string) $line['amount'];
            if ($component->affectsEmployee() && $component->liability_account_id) {
                $this->add($net, $component->liability_account_id, '-'.$amount);        // Cr payable (from gross)
            }
            if ($component->affectsEmployer() && $component->expense_account_id && $component->liability_account_id) {
                $this->add($net, $component->expense_account_id, $amount);              // Dr employer cost
                $this->add($net, $component->liability_account_id, '-'.$amount);        // Cr payable
            }
        }

        $totals['gross'] = bcadd($totals['gross'], $result->gross, 2);
        $totals['employee'] = bcadd($totals['employee'], $result->employeeDeductions, 2);
        $totals['employer'] = bcadd($totals['employer'], $result->employerContributions, 2);
        $totals['net'] = bcadd($totals['net'], $result->netPay, 2);
    }

    /**
     * @param  array<int, string>  $net
     */
    private function add(array &$net, int $accountId, string $amount): void
    {
        $net[$accountId] = bcadd($net[$accountId] ?? '0', $amount, 2);
    }

    /**
     * Turn the signed per-account net map into balanced journal lines.
     *
     * @param  array<int, string>  $net
     * @return JournalLineInput[]
     */
    private function journalLines(array $net): array
    {
        $lines = [];
        foreach ($net as $accountId => $amount) {
            if (bccomp($amount, '0', 2) > 0) {
                $lines[] = new JournalLineInput(accountId: $accountId, debit: $amount);
            } elseif (bccomp($amount, '0', 2) < 0) {
                $lines[] = new JournalLineInput(accountId: $accountId, credit: bcmul($amount, '-1', 2));
            }
        }

        return $lines;
    }
}
