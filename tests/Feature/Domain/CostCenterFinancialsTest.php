<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\Exceptions\PostingException;
use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\CostCenters\CostCenterFinancials;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CostCenterFinancialsTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    private Entity $entity;

    private FiscalYear $fy;

    private Account $cash;

    private Account $offering;

    private Account $venue;

    private CostCenter $conference;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $this->org = Organisation::factory()->create();
        $this->entity = Entity::factory()->create([
            'organisation_id' => $this->org->id,
            'transacting_currency_code' => 'UGX',
        ]);
        $this->fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $this->fy->id]);

        $this->cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $this->org->id]);
        $this->offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $this->org->id]);
        $this->venue = Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $this->org->id]);

        $this->conference = CostCenter::factory()->project()->create(['entity_id' => $this->entity->id]);
    }

    private function postEntry(array $lines): void
    {
        // System-post directly (bypassing approval) to set up reportable data.
        app(PostJournal::class)->handle(new PostJournalData(
            entity: $this->entity,
            journalDate: '2026-06-15',
            lines: $lines,
        ));
    }

    public function test_project_pnl_aggregates_tagged_lines(): void
    {
        // Income: 800,000 offering tagged to the conference.
        $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '800000'),
            new JournalLineInput(accountId: $this->offering->id, credit: '800000', costCenterId: $this->conference->id),
        ]);

        // Expense: 300,000 venue tagged to the conference.
        $this->postEntry([
            new JournalLineInput(accountId: $this->venue->id, debit: '300000', costCenterId: $this->conference->id),
            new JournalLineInput(accountId: $this->cash->id, credit: '300000'),
        ]);

        $pnl = app(CostCenterFinancials::class)->profitAndLoss($this->conference, $this->fy);

        $this->assertSame('800000.00', $pnl['revenue']);
        $this->assertSame('300000.00', $pnl['expense']);
        $this->assertSame('500000.00', $pnl['net']);
    }

    public function test_budget_vs_actual_flags_over_budget(): void
    {
        Budget::factory()->create([
            'cost_center_id' => $this->conference->id,
            'fiscal_year_id' => $this->fy->id,
            'amount' => '250000.00',
        ]);

        $this->postEntry([
            new JournalLineInput(accountId: $this->venue->id, debit: '300000', costCenterId: $this->conference->id),
            new JournalLineInput(accountId: $this->cash->id, credit: '300000'),
        ]);

        $bva = app(CostCenterFinancials::class)->budgetVsActual($this->conference, $this->fy);

        $this->assertSame('250000.00', $bva['budget']);
        $this->assertSame('300000.00', $bva['actual']);
        $this->assertSame('-50000.00', $bva['variance']);
        $this->assertTrue($bva['over_budget']);
    }

    public function test_cost_center_from_another_entity_is_rejected(): void
    {
        $otherEntity = Entity::factory()->create(['organisation_id' => $this->org->id]);
        $foreignCc = CostCenter::factory()->create(['entity_id' => $otherEntity->id]);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('does not belong to this entity');

        $this->postEntry([
            new JournalLineInput(accountId: $this->venue->id, debit: '100', costCenterId: $foreignCc->id),
            new JournalLineInput(accountId: $this->cash->id, credit: '100'),
        ]);
    }
}
