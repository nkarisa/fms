<?php

namespace App\Domain\Payroll;

use App\Models\Account;
use App\Models\Country;
use App\Models\Jurisdiction;
use App\Models\Organisation;
use App\Models\StatutoryComponent;
use App\Models\StatutoryProfile;
use App\Models\StatutoryReturnDefinition;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the Uganda and Kenya statutory regimes from requirements Appendix A,
 * entirely as data through the generic engine. Liability/expense accounts are
 * created under the organisation's chart of accounts. Rates are seed data —
 * editable and effective-dated; verify against current law before go-live.
 */
class BuildStatutoryRegime
{
    public function uganda(Organisation $org, string $effectiveDate = '2026-01-01'): StatutoryProfile
    {
        return DB::transaction(function () use ($org, $effectiveDate) {
            $profile = $this->profile($org, 'UG', 'Uganda', 'Uganda PAYE & NSSF', $effectiveDate);

            $nssfPayable = $this->account($org, '2210', 'NSSF Payable', Account::TYPE_LIABILITY);
            $nssfExpense = $this->account($org, '5210', 'NSSF Employer Expense', Account::TYPE_EXPENSE);
            $payePayable = $this->account($org, '2200', 'PAYE Payable', Account::TYPE_LIABILITY);

            $this->component($profile, 'nssf_ee', 'NSSF (Employee 5%)', StatutoryComponent::STRATEGY_PERCENTAGE, 'gross', StatutoryComponent::PAYER_EMPLOYEE, 1, ['rate' => '0.05'], $nssfPayable->id);
            $this->component($profile, 'nssf_er', 'NSSF (Employer 10%)', StatutoryComponent::STRATEGY_PERCENTAGE, 'gross', StatutoryComponent::PAYER_EMPLOYER, 2, ['rate' => '0.10'], $nssfPayable->id, $nssfExpense->id);

            $paye = $this->component($profile, 'paye', 'PAYE', StatutoryComponent::STRATEGY_PROGRESSIVE, 'gross', StatutoryComponent::PAYER_EMPLOYEE, 3, [], $payePayable->id);
            $this->brackets($paye, [
                ['0', '235000', '0'],
                ['235000', '335000', '0.10'],
                ['335000', '410000', '0.20'],
                ['410000', '10000000', '0.30'],
                ['10000000', null, '0.40'], // 30% + 10% surcharge above 10m
            ]);

            return $profile->load('components.brackets');
        });
    }

    public function kenya(Organisation $org, string $effectiveDate = '2026-01-01'): StatutoryProfile
    {
        return DB::transaction(function () use ($org, $effectiveDate) {
            $profile = $this->profile($org, 'KE', 'Kenya', 'Kenya PAYE, NSSF, SHIF & Housing Levy', $effectiveDate);

            $nssfPayable = $this->account($org, '2211', 'NSSF Payable (KE)', Account::TYPE_LIABILITY);
            $nssfExpense = $this->account($org, '5211', 'NSSF Employer Expense (KE)', Account::TYPE_EXPENSE);
            $shifPayable = $this->account($org, '2212', 'SHIF Payable', Account::TYPE_LIABILITY);
            $housingPayable = $this->account($org, '2213', 'Housing Levy Payable', Account::TYPE_LIABILITY);
            $housingExpense = $this->account($org, '5213', 'Housing Levy Employer Expense', Account::TYPE_EXPENSE);
            $payePayable = $this->account($org, '2201', 'PAYE Payable (KE)', Account::TYPE_LIABILITY);

            // NSSF 6% capped at pensionable-pay ceiling, employee + employer.
            $this->component($profile, 'nssf_ee', 'NSSF (Employee)', StatutoryComponent::STRATEGY_TIERED_CAP, 'gross', StatutoryComponent::PAYER_EMPLOYEE, 1, ['rate' => '0.06', 'ceiling' => '36000'], $nssfPayable->id);
            $this->component($profile, 'nssf_er', 'NSSF (Employer)', StatutoryComponent::STRATEGY_TIERED_CAP, 'gross', StatutoryComponent::PAYER_EMPLOYER, 2, ['rate' => '0.06', 'ceiling' => '36000'], $nssfPayable->id, $nssfExpense->id);
            $this->component($profile, 'shif', 'SHIF (2.75%)', StatutoryComponent::STRATEGY_PERCENTAGE, 'gross', StatutoryComponent::PAYER_EMPLOYEE, 3, ['rate' => '0.0275'], $shifPayable->id);
            $this->component($profile, 'housing_ee', 'Housing Levy (Employee 1.5%)', StatutoryComponent::STRATEGY_PERCENTAGE, 'gross', StatutoryComponent::PAYER_EMPLOYEE, 4, ['rate' => '0.015'], $housingPayable->id);
            $this->component($profile, 'housing_er', 'Housing Levy (Employer 1.5%)', StatutoryComponent::STRATEGY_PERCENTAGE, 'gross', StatutoryComponent::PAYER_EMPLOYER, 5, ['rate' => '0.015'], $housingPayable->id, $housingExpense->id);

            // PAYE on (gross − NSSF), with personal relief.
            $paye = $this->component($profile, 'paye', 'PAYE', StatutoryComponent::STRATEGY_PROGRESSIVE, 'gross - nssf_ee', StatutoryComponent::PAYER_EMPLOYEE, 6, ['relief' => '2400'], $payePayable->id);
            $this->brackets($paye, [
                ['0', '24000', '0.10'],
                ['24000', '32333', '0.25'],
                ['32333', '500000', '0.30'],
                ['500000', '800000', '0.325'],
                ['800000', null, '0.35'],
            ]);

            return $profile->load('components.brackets');
        });
    }

    /**
     * Seed the reference Uganda PAYE return definition (FR-PAY-8). Other formats
     * and countries are added as data via the same shape.
     */
    public function ugandaReturn(string $effectiveDate = '2026-01-01'): StatutoryReturnDefinition
    {
        $jurisdiction = Jurisdiction::whereHas('country', fn ($q) => $q->where('iso2', 'UG'))->firstOrFail();

        return $jurisdiction->statutoryReturnDefinitions()->firstOrCreate(
            ['code' => 'UG-PAYE', 'effective_date' => $effectiveDate],
            [
                'name' => 'Uganda PAYE Return',
                'output_format' => 'csv',
                'columns' => [
                    ['key' => 'employee', 'label' => 'Employee', 'source' => 'employee.code'],
                    ['key' => 'name', 'label' => 'Name', 'source' => 'employee.name'],
                    ['key' => 'gross', 'label' => 'Gross Pay', 'source' => 'payslip.gross'],
                    ['key' => 'paye', 'label' => 'PAYE', 'source' => 'component:paye'],
                    ['key' => 'nssf', 'label' => 'NSSF (Employee)', 'source' => 'component:nssf_ee'],
                ],
            ],
        );
    }

    private function profile(Organisation $org, string $iso2, string $countryName, string $name, string $effectiveDate): StatutoryProfile
    {
        $country = Country::firstOrCreate(
            ['iso2' => $iso2],
            ['name' => $countryName, 'default_currency_code' => $org->base_currency_code],
        );
        $jurisdiction = Jurisdiction::firstOrCreate(
            ['country_id' => $country->id, 'region' => null],
            ['name' => $countryName],
        );

        return $jurisdiction->profiles()->create(['name' => $name, 'effective_date' => $effectiveDate]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function component(StatutoryProfile $profile, string $code, string $name, string $strategy, string $base, string $payer, int $order, array $params, ?int $liabilityAccountId = null, ?int $expenseAccountId = null): StatutoryComponent
    {
        return $profile->components()->create([
            'code' => $code,
            'name' => $name,
            'strategy' => $strategy,
            'base_expression' => $base,
            'payer' => $payer,
            'pipeline_order' => $order,
            'params' => $params,
            'liability_account_id' => $liabilityAccountId,
            'expense_account_id' => $expenseAccountId,
        ]);
    }

    /**
     * @param  array<int, array{0:string,1:?string,2:string}>  $bands
     */
    private function brackets(StatutoryComponent $component, array $bands): void
    {
        foreach ($bands as $i => [$lower, $upper, $rate]) {
            $component->brackets()->create([
                'lower_bound' => $lower,
                'upper_bound' => $upper,
                'rate' => $rate,
                'sort' => $i,
            ]);
        }
    }

    private function account(Organisation $org, string $code, string $name, string $type): Account
    {
        return Account::firstOrCreate(
            ['organisation_id' => $org->id, 'code' => $code],
            ['name' => $name, 'type' => $type, 'normal_balance' => Account::normalBalanceFor($type), 'is_postable' => true],
        );
    }
}
