<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Dashboard\BuildDashboardSnapshot;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\ApprovalRequest;
use App\Models\ApprovalWorkflow;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_snapshot_captures_core_health_metrics_from_approved_records(): void
    {
        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $entity = Entity::factory()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'UGX']);
        $fy = FiscalYear::factory()->create(['entity_id' => $entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);

        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id]);
        $offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id]);
        $venue = Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $org->id]);

        $post = fn (array $l) => app(PostJournal::class)->handle(new PostJournalData(entity: $entity, journalDate: '2026-06-15', lines: $l));
        $post([
            new JournalLineInput(accountId: $cash->id, debit: '800000'),
            new JournalLineInput(accountId: $offering->id, credit: '800000'),
        ]);
        $post([
            new JournalLineInput(accountId: $venue->id, debit: '300000'),
            new JournalLineInput(accountId: $cash->id, credit: '300000'),
        ]);

        $snapshot = app(BuildDashboardSnapshot::class)->forEntity($entity, '2026-06-30');
        $m = $snapshot->metrics;

        $this->assertSame('UGX', $snapshot->currency_code);
        $this->assertSame('800000.00', $m['revenue_ytd']);
        $this->assertSame('300000.00', $m['expense_ytd']);
        $this->assertSame('500000.00', $m['surplus_ytd']);
        $this->assertSame('500000.00', $m['total_assets']);   // cash net
        $this->assertSame('500000.00', $m['net_assets']);
        $this->assertSame(0, $m['approval_backlog']);
    }

    public function test_snapshot_counts_approval_backlog(): void
    {
        Currency::insert([['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true]]);
        $org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $entity = Entity::factory()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'USD']);

        $workflow = ApprovalWorkflow::create([
            'organisation_id' => $org->id, 'record_type' => 'journal', 'name' => 'WF', 'version' => 1, 'is_active' => true,
        ]);

        // Two pending approval requests for this entity.
        foreach ([1, 2] as $i) {
            ApprovalRequest::create([
                'approval_workflow_id' => $workflow->id,
                'approvable_type' => 'journal',
                'approvable_id' => $i,
                'entity_id' => $entity->id,
                'status' => ApprovalRequest::STATUS_PENDING,
            ]);
        }

        $snapshot = app(BuildDashboardSnapshot::class)->forEntity($entity, '2026-06-30');

        $this->assertSame(2, $snapshot->metrics['approval_backlog']);
    }
}
