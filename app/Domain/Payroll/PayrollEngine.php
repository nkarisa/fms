<?php

namespace App\Domain\Payroll;

use App\Domain\Payroll\Strategies\StrategyResolver;
use App\Models\PayslipLine;
use App\Models\StatutoryComponent;
use App\Models\StatutoryProfile;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

/**
 * Runs a jurisdiction's statutory components as an ordered pipeline. Each
 * component resolves its symbolic base against an accumulating context (so a
 * later component can depend on an earlier result, e.g. PAYE on gross − NSSF),
 * then its strategy computes the amount. Not a flat sum (FR-PAY-3c).
 */
class PayrollEngine
{
    public function __construct(
        private StrategyResolver $strategies,
        private ExpressionLanguage $expression,
    ) {}

    public function compute(StatutoryProfile $profile, string $gross): PayrollComputation
    {
        $context = ['gross' => (float) $gross];
        $lines = [];
        $employee = '0.00';
        $employer = '0.00';

        foreach ($profile->components as $component) {
            $base = $this->resolveBase($component->base_expression, $context);
            $amount = $this->strategies->for($component->strategy)->compute($base, $component);
            $amount = $this->applyRelief($amount, $component);
            $amount = $this->round($amount, $component);

            // Expose this result to later components in the pipeline.
            $context[$component->code] = (float) $amount;

            $trace = [
                'strategy' => $component->strategy,
                'base_expression' => $component->base_expression,
                'base' => $base,
                'params' => $component->params,
                'statutory_profile_id' => $profile->id,
                'statutory_component_id' => $component->id,
            ];

            if ($component->affectsEmployee()) {
                $employee = bcadd($employee, $amount, 2);
                $lines[] = $this->line($component, PayslipLine::TYPE_STATUTORY_EMPLOYEE, $base, $amount, $trace);
            }
            if ($component->affectsEmployer()) {
                $employer = bcadd($employer, $amount, 2);
                $lines[] = $this->line($component, PayslipLine::TYPE_STATUTORY_EMPLOYER, $base, $amount, $trace);
            }
        }

        return new PayrollComputation(
            gross: bcadd($gross, '0', 2),
            lines: $lines,
            employeeDeductions: $employee,
            employerContributions: $employer,
            netPay: bcsub($gross, $employee, 2),
        );
    }

    /**
     * @param  array<string, float>  $context
     */
    private function resolveBase(string $expression, array $context): string
    {
        $value = $this->expression->evaluate($expression, $context);

        return number_format((float) $value, 2, '.', '');
    }

    private function applyRelief(string $amount, StatutoryComponent $component): string
    {
        $relief = $component->param('relief');
        if ($relief === null) {
            return $amount;
        }

        $net = bcsub($amount, (string) $relief, 2);

        return bccomp($net, '0', 2) < 0 ? '0.00' : $net;
    }

    private function round(string $amount, StatutoryComponent $component): string
    {
        $decimals = (int) $component->param('rounding', 2);

        return number_format((float) $amount, $decimals, '.', '');
    }

    /**
     * @param  array<string, mixed>  $trace
     * @return array<string, mixed>
     */
    private function line(StatutoryComponent $component, string $type, string $base, string $amount, array $trace): array
    {
        return [
            'statutory_component_id' => $component->id,
            'type' => $type,
            'code' => $component->code,
            'label' => $component->name,
            'base' => $base,
            'amount' => $amount,
            'trace' => $trace,
        ];
    }
}
