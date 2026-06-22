<?php

namespace Tests\Feature\Domain;

use App\Domain\Payroll\BuildStatutoryRegime;
use App\Domain\Payroll\GenerateStatutoryReturn;
use App\Domain\Payroll\RunPayroll;
use App\Domain\Payroll\RunPayrollData;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatutoryReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_uganda_paye_return_maps_payroll_data_to_configured_columns(): void
    {
        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        app(BuildStatutoryRegime::class)->uganda($org);
        $definition = app(BuildStatutoryRegime::class)->ugandaReturn();
        $uganda = Country::where('iso2', 'UG')->first();

        $entity = Entity::factory()->create([
            'organisation_id' => $org->id, 'transacting_currency_code' => 'UGX', 'country_id' => $uganda->id,
        ]);
        $fy = FiscalYear::factory()->create(['entity_id' => $entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);

        Employee::factory()->create(['entity_id' => $entity->id, 'code' => 'E1', 'first_name' => 'Jane', 'last_name' => 'Doe', 'gross_salary' => '1000000.00']);

        $run = app(RunPayroll::class)->handle(new RunPayrollData(
            entity: $entity,
            periodDate: '2026-06-01',
            salariesExpenseAccountId: Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $org->id])->id,
            netPayPayableAccountId: Account::factory()->type(Account::TYPE_LIABILITY)->create(['organisation_id' => $org->id])->id,
        ));

        $return = app(GenerateStatutoryReturn::class)->handle($run, $definition);

        $this->assertSame(['Employee', 'Name', 'Gross Pay', 'PAYE', 'NSSF (Employee)'], $return['columns']);
        $this->assertCount(1, $return['rows']);
        $this->assertSame(['E1', 'Jane Doe', '1000000.00', '202000.00', '50000.00'], $return['rows'][0]);
    }
}
