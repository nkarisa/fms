<?php

namespace Tests\Feature\Domain;

use App\Domain\Payroll\BuildStatutoryRegime;
use App\Domain\Payroll\RunPayroll;
use App\Domain\Payroll\RunPayrollData;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\Organisation;
use App\Models\PayrollRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PayrollRunTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    private Entity $entity;

    private Account $salaries;

    private Account $netPay;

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
            'organisation_id' => $this->org->id,
            'transacting_currency_code' => 'UGX',
            'country_id' => $uganda->id,
        ]);

        $fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);

        $this->salaries = Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $this->org->id, 'code' => '5000']);
        $this->netPay = Account::factory()->type(Account::TYPE_LIABILITY)->create(['organisation_id' => $this->org->id, 'code' => '2100']);

        Employee::factory()->create(['entity_id' => $this->entity->id, 'gross_salary' => '1000000.00']);
    }

    private function runPayroll(): PayrollRun
    {
        return app(RunPayroll::class)->handle(new RunPayrollData(
            entity: $this->entity,
            periodDate: '2026-06-01',
            salariesExpenseAccountId: $this->salaries->id,
            netPayPayableAccountId: $this->netPay->id,
        ));
    }

    public function test_payroll_run_computes_totals_and_writes_payslips(): void
    {
        $run = $this->runPayroll();

        $this->assertSame('1000000.00', $run->total_gross);
        $this->assertSame('252000.00', $run->total_employee_deductions);
        $this->assertSame('100000.00', $run->total_employer_contributions);
        $this->assertSame('748000.00', $run->total_net_pay);
        $this->assertCount(1, $run->payslips);
    }

    public function test_payroll_posts_one_balanced_gated_journal(): void
    {
        $run = $this->runPayroll();
        $journal = Journal::with('lines')->find($run->journal_id);

        $this->assertSame(Journal::STATUS_DRAFT, $journal->status); // approval-gated
        $this->assertEquals((float) $journal->totalDebit(), (float) $journal->totalCredit());
        // Dr salaries 1,000,000 + Dr employer NSSF 100,000 = 1,100,000.
        $this->assertEquals(1100000.00, (float) $journal->totalDebit());
    }

    public function test_payroll_is_idempotent_per_period(): void
    {
        $this->runPayroll();

        $this->expectException(RuntimeException::class);
        $this->runPayroll();
    }
}
