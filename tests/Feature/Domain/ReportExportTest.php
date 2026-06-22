<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Reporting\ExportTrialBalance;
use App\Domain\Storage\StorageBackendManager;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use App\Models\StorageBackendConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/exports');
        File::deleteDirectory($this->root);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_trial_balance_exports_a_csv_document_to_the_backend(): void
    {
        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);
        StorageBackendConfig::create([
            'name' => 'Local', 'driver' => StorageBackendConfig::DRIVER_LOCAL,
            'settings' => ['root' => $this->root], 'is_active' => true,
        ]);

        $org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $entity = Entity::factory()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'UGX']);
        $fy = FiscalYear::factory()->create(['entity_id' => $entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);
        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1000']);
        $rev = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id, 'code' => '4000']);

        app(PostJournal::class)->handle(new PostJournalData(
            entity: $entity, journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $cash->id, debit: '800000'),
                new JournalLineInput(accountId: $rev->id, credit: '800000'),
            ],
        ));

        $document = app(ExportTrialBalance::class)->handle($entity, '2026-06-30');

        $this->assertSame('text/csv', $document->mime_type);
        $disk = app(StorageBackendManager::class)->active();
        $this->assertTrue($disk->exists($document->path));

        $csv = $disk->get($document->path);
        $this->assertStringContainsString('Code,Account,Type,Debit,Credit', $csv);
        $this->assertStringContainsString('TOTAL', $csv);
        $this->assertStringContainsString('800000.00', $csv);
    }
}
