<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Payroll\GeneratePayslipDocument;
use App\Domain\Reporting\ExportTrialBalance;
use App\Domain\Storage\StorageBackendManager;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\StorageBackendConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PdfRenderingTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private Organisation $org;

    private Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/pdf');
        File::deleteDirectory($this->root);

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);
        StorageBackendConfig::create([
            'name' => 'Local', 'driver' => StorageBackendConfig::DRIVER_LOCAL,
            'settings' => ['root' => $this->root], 'is_active' => true,
        ]);

        $this->org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $this->entity = Entity::factory()->create(['organisation_id' => $this->org->id, 'transacting_currency_code' => 'UGX']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_payslip_renders_to_a_pdf_document(): void
    {
        $employee = Employee::factory()->create(['entity_id' => $this->entity->id]);
        $run = PayrollRun::create([
            'entity_id' => $this->entity->id, 'period_date' => '2026-06-01',
            'status' => PayrollRun::STATUS_COMPUTED, 'currency_code' => 'UGX',
        ]);
        $payslip = Payslip::create([
            'payroll_run_id' => $run->id, 'employee_id' => $employee->id,
            'currency_code' => 'UGX', 'gross' => '1000000.00', 'net_pay' => '748000.00',
        ]);
        $payslip->lines()->create(['type' => PayslipLine::TYPE_EARNING, 'label' => 'Gross pay', 'amount' => '1000000.00']);
        $payslip->lines()->create(['type' => PayslipLine::TYPE_NET, 'label' => 'Net pay', 'amount' => '748000.00']);

        $document = app(GeneratePayslipDocument::class)->handle($payslip);

        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertStringEndsWith('.pdf', $document->original_name);

        $contents = app(StorageBackendManager::class)->active()->get($document->path);
        $this->assertStringStartsWith('%PDF', $contents);
    }

    public function test_trial_balance_exports_a_pdf(): void
    {
        $fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);
        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $this->org->id, 'code' => '1000']);
        $rev = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $this->org->id, 'code' => '4000']);

        app(PostJournal::class)->handle(new PostJournalData(
            entity: $this->entity, journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $cash->id, debit: '800000'),
                new JournalLineInput(accountId: $rev->id, credit: '800000'),
            ],
        ));

        $document = app(ExportTrialBalance::class)->handle($this->entity, '2026-06-30', ExportTrialBalance::FORMAT_PDF);

        $this->assertSame('application/pdf', $document->mime_type);
        $contents = app(StorageBackendManager::class)->active()->get($document->path);
        $this->assertStringStartsWith('%PDF', $contents);
    }
}
