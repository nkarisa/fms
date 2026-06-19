<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Approvals\BuildDefaultWorkflow;
use App\Domain\Approvals\SubmitForApproval;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\ApprovalRequest;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApprovalApiTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    private Entity $entity;

    private ApprovalRequest $request;

    private Journal $journal;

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
        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $this->org->id]);
        $offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $this->org->id]);

        app(BuildDefaultWorkflow::class)->forOrganisation($this->org);

        $this->journal = app(PostJournal::class)->draft(new PostJournalData(
            entity: $this->entity,
            journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $cash->id, debit: '500000'),
                new JournalLineInput(accountId: $offering->id, credit: '500000'),
            ],
        ));

        $this->request = app(SubmitForApproval::class)->handle($this->journal, User::factory()->create());
    }

    public function test_inbox_lists_only_requests_the_user_can_act_on(): void
    {
        $head = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        $stranger = User::factory()->create();

        Sanctum::actingAs($head);
        $this->getJson('/api/v1/approvals/inbox')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.record_type', 'journal');

        Sanctum::actingAs($stranger);
        $this->getJson('/api/v1/approvals/inbox')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_eligible_user_can_approve_via_api_and_advance_the_stage(): void
    {
        $head = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        Sanctum::actingAs($head);

        $this->postJson("/api/v1/approvals/{$this->request->id}/approve", ['comment' => 'Looks good'])
            ->assertOk()
            ->assertJsonPath('data.status', ApprovalRequest::STATUS_PENDING)
            ->assertJsonPath('data.current_stage.name', 'Treasury');
    }

    public function test_full_walk_through_api_posts_the_journal(): void
    {
        $head = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        $treasurer = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_TREASURER);
        $hq = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_HQ_FINAL);

        Sanctum::actingAs($head);
        $this->postJson("/api/v1/approvals/{$this->request->id}/approve")->assertOk();
        Sanctum::actingAs($treasurer);
        $this->postJson("/api/v1/approvals/{$this->request->id}/approve")->assertOk();
        Sanctum::actingAs($hq);
        $this->postJson("/api/v1/approvals/{$this->request->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', ApprovalRequest::STATUS_APPROVED);

        $this->assertSame(Journal::STATUS_POSTED, $this->journal->fresh()->status);
    }

    public function test_ineligible_user_approve_is_rejected_with_422(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/approvals/{$this->request->id}/approve")
            ->assertStatus(422);
    }

    public function test_reject_requires_a_comment(): void
    {
        $head = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        Sanctum::actingAs($head);

        $this->postJson("/api/v1/approvals/{$this->request->id}/reject")
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('comment');

        $this->postJson("/api/v1/approvals/{$this->request->id}/reject", ['comment' => 'Wrong account'])
            ->assertOk()
            ->assertJsonPath('data.status', ApprovalRequest::STATUS_REJECTED);
    }

    public function test_inbox_requires_authentication(): void
    {
        $this->getJson('/api/v1/approvals/inbox')->assertUnauthorized();
    }
}
