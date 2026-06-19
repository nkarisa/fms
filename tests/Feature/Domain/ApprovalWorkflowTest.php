<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Approvals\BuildDefaultWorkflow;
use App\Domain\Approvals\DecideApproval;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Domain\Approvals\SubmitForApproval;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStage;
use App\Models\ApprovalStageActor;
use App\Models\ApprovalWorkflow;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    private Entity $entity;

    private Account $cash;

    private Account $offering;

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
        $fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);
        $this->cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $this->org->id]);
        $this->offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $this->org->id]);
    }

    private function draftJournal(): Journal
    {
        return app(PostJournal::class)->draft(new PostJournalData(
            entity: $this->entity,
            journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $this->cash->id, debit: '500000'),
                new JournalLineInput(accountId: $this->offering->id, credit: '500000'),
            ],
        ));
    }

    private function userWithRole(string $role): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    public function test_default_workflow_walks_three_stages_then_posts_the_journal(): void
    {
        app(BuildDefaultWorkflow::class)->forOrganisation($this->org);

        $originator = User::factory()->create();
        $head = $this->userWithRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        $treasurer = $this->userWithRole(BuildDefaultWorkflow::ROLE_TREASURER);
        $hq = $this->userWithRole(BuildDefaultWorkflow::ROLE_HQ_FINAL);

        $journal = $this->draftJournal();
        $this->assertSame(Journal::STATUS_DRAFT, $journal->status);

        $request = app(SubmitForApproval::class)->handle($journal, $originator);
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->status);

        app(DecideApproval::class)->approve($request->fresh(), $head);
        app(DecideApproval::class)->approve($request->fresh(), $treasurer);
        $this->assertSame(Journal::STATUS_DRAFT, $journal->fresh()->status, 'Not posted until final stage.');

        app(DecideApproval::class)->approve($request->fresh(), $hq);

        $this->assertSame(ApprovalRequest::STATUS_APPROVED, $request->fresh()->status);
        $this->assertSame(Journal::STATUS_POSTED, $journal->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'journal.posted', 'auditable_id' => $journal->id]);
    }

    public function test_originator_cannot_approve_their_own_record(): void
    {
        app(BuildDefaultWorkflow::class)->forOrganisation($this->org);

        // Originator also happens to hold the Location Head role.
        $originator = $this->userWithRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        $journal = $this->draftJournal();
        $request = app(SubmitForApproval::class)->handle($journal, $originator);

        $this->expectException(ApprovalException::class);
        app(DecideApproval::class)->approve($request, $originator);
    }

    public function test_rejection_stops_the_workflow_and_journal_is_not_posted(): void
    {
        app(BuildDefaultWorkflow::class)->forOrganisation($this->org);
        $originator = User::factory()->create();
        $head = $this->userWithRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);

        $journal = $this->draftJournal();
        $request = app(SubmitForApproval::class)->handle($journal, $originator);

        app(DecideApproval::class)->reject($request, $head, 'Wrong account.');

        $this->assertSame(ApprovalRequest::STATUS_REJECTED, $request->fresh()->status);
        $this->assertSame(Journal::STATUS_DRAFT, $journal->fresh()->status);
    }

    public function test_ineligible_user_cannot_act(): void
    {
        app(BuildDefaultWorkflow::class)->forOrganisation($this->org);
        $originator = User::factory()->create();
        $stranger = User::factory()->create(); // no role

        $request = app(SubmitForApproval::class)->handle($this->draftJournal(), $originator);

        $this->expectException(ApprovalException::class);
        app(DecideApproval::class)->approve($request, $stranger);
    }

    public function test_all_rule_requires_every_assigned_user(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $stage = $this->singleStageWorkflow(ApprovalStage::RULE_ALL, [$a->id, $b->id]);

        $request = app(SubmitForApproval::class)->handle($this->draftJournal(), User::factory()->create());

        app(DecideApproval::class)->approve($request->fresh(), $a);
        $this->assertTrue($request->fresh()->isPending(), 'Still pending until all approve.');

        app(DecideApproval::class)->approve($request->fresh(), $b);
        $this->assertSame(ApprovalRequest::STATUS_APPROVED, $request->fresh()->status);
    }

    public function test_n_of_m_rule_requires_quorum(): void
    {
        $users = User::factory()->count(3)->create();
        $this->singleStageWorkflow(ApprovalStage::RULE_N_OF_M, $users->pluck('id')->all(), quorum: 2);

        $request = app(SubmitForApproval::class)->handle($this->draftJournal(), User::factory()->create());

        app(DecideApproval::class)->approve($request->fresh(), $users[0]);
        $this->assertTrue($request->fresh()->isPending());

        app(DecideApproval::class)->approve($request->fresh(), $users[1]);
        $this->assertSame(ApprovalRequest::STATUS_APPROVED, $request->fresh()->status);
    }

    /**
     * Build a one-stage workflow with the given rule and directly-assigned users.
     *
     * @param  int[]  $userIds
     */
    private function singleStageWorkflow(string $rule, array $userIds, ?int $quorum = null): ApprovalStage
    {
        $workflow = ApprovalWorkflow::create([
            'organisation_id' => $this->org->id,
            'record_type' => 'journal',
            'name' => 'Test',
            'version' => 1,
            'is_active' => true,
        ]);
        $stage = ApprovalStage::create([
            'approval_workflow_id' => $workflow->id,
            'position' => 1,
            'name' => 'Only Stage',
            'rule' => $rule,
            'quorum' => $quorum,
            'allow_self_approval' => false,
        ]);
        foreach ($userIds as $id) {
            $stage->actors()->create([
                'actor_type' => ApprovalStageActor::TYPE_USER,
                'actor_value' => (string) $id,
            ]);
        }

        return $stage;
    }
}
