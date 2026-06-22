<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Approvals\DecideApproval;
use App\Domain\Approvals\EscalateOverdueApprovals;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Domain\Approvals\SubmitForApproval;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\ApprovalAction;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStage;
use App\Models\ApprovalStageActor;
use App\Models\ApprovalWorkflow;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApprovalEscalationTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalRequest $request;

    private User $assignedActor;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $org = Organisation::factory()->create();
        $entity = Entity::factory()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'UGX']);
        $fy = FiscalYear::factory()->create(['entity_id' => $entity->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);
        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id]);
        $rev = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id]);

        // One-stage workflow with a 24h SLA escalating to "Escalation Manager".
        Role::findOrCreate('Escalation Manager');
        $workflow = ApprovalWorkflow::create(['organisation_id' => $org->id, 'record_type' => 'journal', 'name' => 'WF', 'version' => 1, 'is_active' => true]);
        $stage = ApprovalStage::create([
            'approval_workflow_id' => $workflow->id, 'position' => 1, 'name' => 'Review',
            'rule' => ApprovalStage::RULE_SINGLE, 'allow_self_approval' => false,
            'escalation_hours' => 24, 'escalate_to_role' => 'Escalation Manager',
        ]);
        $this->assignedActor = User::factory()->create();
        $stage->actors()->create(['actor_type' => ApprovalStageActor::TYPE_USER, 'actor_value' => (string) $this->assignedActor->id]);

        $draft = app(PostJournal::class)->draft(new PostJournalData(
            entity: $entity, journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $cash->id, debit: '100'),
                new JournalLineInput(accountId: $rev->id, credit: '100'),
            ],
        ));
        $this->request = app(SubmitForApproval::class)->handle($draft, User::factory()->create());
    }

    public function test_overdue_request_is_escalated_and_logged(): void
    {
        $count = app(EscalateOverdueApprovals::class)->handle(now()->addHours(25));

        $this->assertSame(1, $count);
        $this->assertTrue($this->request->fresh()->isEscalated());
        $this->assertDatabaseHas('approval_actions', [
            'approval_request_id' => $this->request->id,
            'decision' => ApprovalAction::DECISION_ESCALATE,
        ]);
    }

    public function test_within_sla_is_not_escalated(): void
    {
        $count = app(EscalateOverdueApprovals::class)->handle(now()->addHours(1));

        $this->assertSame(0, $count);
        $this->assertFalse($this->request->fresh()->isEscalated());
    }

    public function test_escalation_role_can_act_only_after_escalation(): void
    {
        $manager = tap(User::factory()->create())->assignRole('Escalation Manager');

        // Before escalation the manager is not an eligible actor.
        try {
            app(DecideApproval::class)->approve($this->request, $manager);
            $this->fail('Manager should not act before escalation.');
        } catch (ApprovalException) {
            // expected
        }

        app(EscalateOverdueApprovals::class)->handle(now()->addHours(25));

        // After escalation the manager can approve.
        app(DecideApproval::class)->approve($this->request->fresh(), $manager);
        $this->assertSame(ApprovalRequest::STATUS_APPROVED, $this->request->fresh()->status);
    }

    public function test_escalation_is_idempotent(): void
    {
        $this->assertSame(1, app(EscalateOverdueApprovals::class)->handle(now()->addHours(25)));
        $this->assertSame(0, app(EscalateOverdueApprovals::class)->handle(now()->addHours(48)));
    }
}
