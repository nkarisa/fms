<?php

namespace Tests\Feature\Api\V1;

use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\InterLocationTransfer;
use App\Models\Journal;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InterLocationTransferApiTest extends TestCase
{
    use RefreshDatabase;

    private Entity $a;

    private Entity $b;

    private Account $cash;

    private Account $dueFrom;

    private Account $dueTo;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $hq = Entity::factory()->hq()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'USD']);
        $this->a = Entity::factory()->childOf($hq)->create(['transacting_currency_code' => 'UGX']);
        $this->b = Entity::factory()->childOf($hq)->create(['transacting_currency_code' => 'UGX']);

        foreach ([$this->a, $this->b] as $entity) {
            $fy = FiscalYear::factory()->create(['entity_id' => $entity->id]);
            AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);
        }

        $this->cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1000']);
        $this->dueFrom = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1100']);
        $this->dueTo = Account::factory()->type(Account::TYPE_LIABILITY)->create(['organisation_id' => $org->id, 'code' => '2000']);
    }

    private function actAsUser(): void
    {
        Sanctum::actingAs(User::factory()->create());
    }

    private function initiatePayload(): array
    {
        return [
            'source_entity_id' => $this->a->id,
            'destination_entity_id' => $this->b->id,
            'amount' => '100000',
            'date' => '2026-06-15',
            'source_cash_account_id' => $this->cash->id,
            'source_due_from_account_id' => $this->dueFrom->id,
            'description' => 'HQ support',
        ];
    }

    public function test_initiate_creates_a_pending_transfer(): void
    {
        $this->actAsUser();
        $this->postJson('/api/v1/transfers', $this->initiatePayload())
            ->assertCreated()
            ->assertJsonPath('data.status', InterLocationTransfer::STATUS_PENDING_ACCEPTANCE)
            ->assertJsonPath('data.source.amount', '100000.00');
    }

    public function test_initiate_rejects_same_source_and_destination(): void
    {
        $this->actAsUser();
        $this->postJson('/api/v1/transfers', [...$this->initiatePayload(), 'destination_entity_id' => $this->a->id])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('destination_entity_id');
    }

    public function test_destination_can_accept_and_dest_leg_posts(): void
    {
        $this->actAsUser();
        $id = $this->postJson('/api/v1/transfers', $this->initiatePayload())->json('data.id');

        $this->postJson("/api/v1/transfers/{$id}/accept", [
            'destination_cash_account_id' => $this->cash->id,
            'destination_due_to_account_id' => $this->dueTo->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', InterLocationTransfer::STATUS_ACCEPTED);

        $transfer = InterLocationTransfer::find($id);
        $this->assertSame(Journal::STATUS_POSTED, Journal::find($transfer->destination_journal_id)->status);
    }

    public function test_destination_can_reject_and_source_leg_reverses(): void
    {
        $this->actAsUser();
        $id = $this->postJson('/api/v1/transfers', $this->initiatePayload())->json('data.id');
        $sourceJournalId = InterLocationTransfer::find($id)->source_journal_id;

        $this->postJson("/api/v1/transfers/{$id}/reject", ['reason' => 'Not expected'])
            ->assertOk()
            ->assertJsonPath('data.status', InterLocationTransfer::STATUS_REJECTED);

        $this->assertSame(Journal::STATUS_REVERSED, Journal::find($sourceJournalId)->status);
    }

    public function test_cannot_accept_an_already_accepted_transfer(): void
    {
        $this->actAsUser();
        $id = $this->postJson('/api/v1/transfers', $this->initiatePayload())->json('data.id');
        $accept = [
            'destination_cash_account_id' => $this->cash->id,
            'destination_due_to_account_id' => $this->dueTo->id,
        ];
        $this->postJson("/api/v1/transfers/{$id}/accept", $accept)->assertOk();

        $this->postJson("/api/v1/transfers/{$id}/accept", $accept)->assertStatus(422);
    }

    public function test_transfers_require_authentication(): void
    {
        $this->getJson('/api/v1/transfers')->assertUnauthorized();
    }
}
