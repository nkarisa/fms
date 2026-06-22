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
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRequest;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalDelegationTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalRequest $request;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $org = Organisation::factory()->create();
        app(BuildDefaultWorkflow::class)->forOrganisation($org);
        $entity = Entity::factory()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'UGX']);
        $fy = FiscalYear::factory()->create(['entity_id' => $entity->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);
        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id]);
        $rev = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id]);

        $draft = app(PostJournal::class)->draft(new PostJournalData(
            entity: $entity, journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $cash->id, debit: '100'),
                new JournalLineInput(accountId: $rev->id, credit: '100'),
            ],
        ));
        $this->request = app(SubmitForApproval::class)->handle($draft, User::factory()->create());
    }

    public function test_active_delegate_can_act_in_place_of_the_role_holder(): void
    {
        $head = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        $delegate = User::factory()->create(); // holds no role

        ApprovalDelegation::create([
            'delegator_id' => $head->id,
            'delegate_id' => $delegate->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        app(DecideApproval::class)->approve($this->request, $delegate);

        $this->assertSame('Treasury', $this->request->fresh()->currentStage->name);
    }

    public function test_expired_delegation_does_not_grant_authority(): void
    {
        $head = tap(User::factory()->create())->assignRole(BuildDefaultWorkflow::ROLE_LOCATION_HEAD);
        $delegate = User::factory()->create();

        ApprovalDelegation::create([
            'delegator_id' => $head->id,
            'delegate_id' => $delegate->id,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDays(5), // expired
        ]);

        $this->expectException(ApprovalException::class);
        app(DecideApproval::class)->approve($this->request, $delegate);
    }
}
