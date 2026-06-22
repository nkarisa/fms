<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Payroll\BuildStatutoryRegime;
use App\Domain\Payroll\Jobs\RunPayrollJob;
use App\Domain\Payroll\RunPayroll;
use App\Domain\Payroll\RunPayrollData;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\JobStatus;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PayrollApiTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    private Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $this->org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        app(BuildStatutoryRegime::class)->uganda($this->org);
        $uganda = Country::where('iso2', 'UG')->first();

        $this->entity = Entity::factory()->create([
            'organisation_id' => $this->org->id, 'transacting_currency_code' => 'UGX', 'country_id' => $uganda->id,
        ]);
        $fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);
        Employee::factory()->create(['entity_id' => $this->entity->id, 'gross_salary' => '1000000.00']);

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_payroll_run_is_queued_and_returns_a_job_handle(): void
    {
        Queue::fake();

        $this->postJson("/api/v1/entities/{$this->entity->id}/payroll-runs", [
            'period_date' => '2026-06-01',
            'salaries_expense_account_id' => Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $this->org->id])->id,
            'net_pay_payable_account_id' => Account::factory()->type(Account::TYPE_LIABILITY)->create(['organisation_id' => $this->org->id])->id,
        ])
            ->assertStatus(202)
            ->assertJsonPath('data.type', 'payroll.run')
            ->assertJsonPath('data.status', JobStatus::STATUS_QUEUED);

        Queue::assertPushed(RunPayrollJob::class);
    }

    public function test_payslips_endpoint_returns_traced_lines(): void
    {
        $run = app(RunPayroll::class)->handle(new RunPayrollData(
            entity: $this->entity,
            periodDate: '2026-06-01',
            salariesExpenseAccountId: Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $this->org->id])->id,
            netPayPayableAccountId: Account::factory()->type(Account::TYPE_LIABILITY)->create(['organisation_id' => $this->org->id])->id,
        ));

        $this->getJson("/api/v1/payroll-runs/{$run->id}/payslips")
            ->assertOk()
            ->assertJsonPath('data.0.net_pay', '748000.00')
            ->assertJsonFragment(['code' => 'paye', 'amount' => '202000.00']);
    }
}
