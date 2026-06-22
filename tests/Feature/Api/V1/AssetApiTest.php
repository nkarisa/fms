<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Assets\Jobs\RunDepreciationJob;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Asset;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\JobStatus;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssetApiTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    private Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true]]);
        $this->org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $this->entity = Entity::factory()->create(['organisation_id' => $this->org->id, 'transacting_currency_code' => 'USD']);
        $fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);

        Sanctum::actingAs(User::factory()->create());
    }

    private function account(string $type): Account
    {
        return Account::factory()->type($type)->create(['organisation_id' => $this->org->id]);
    }

    public function test_create_an_asset(): void
    {
        $payload = [
            'entity_id' => $this->entity->id,
            'code' => 'AST-001',
            'name' => 'Generator',
            'asset_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'depreciation_expense_account_id' => $this->account(Account::TYPE_EXPENSE)->id,
            'accumulated_depreciation_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'acquisition_date' => '2026-06-01',
            'cost' => '1200000',
            'depreciation_method' => Asset::METHOD_STRAIGHT_LINE,
            'useful_life_months' => 60,
        ];

        $this->postJson('/api/v1/assets', $payload)
            ->assertCreated()
            ->assertJsonPath('data.code', 'AST-001')
            ->assertJsonPath('data.net_book_value', '1200000.00');
    }

    public function test_straight_line_requires_useful_life(): void
    {
        $this->postJson('/api/v1/assets', [
            'entity_id' => $this->entity->id,
            'code' => 'AST-002',
            'name' => 'Vehicle',
            'asset_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'depreciation_expense_account_id' => $this->account(Account::TYPE_EXPENSE)->id,
            'accumulated_depreciation_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'acquisition_date' => '2026-06-01',
            'cost' => '500000',
            'depreciation_method' => Asset::METHOD_STRAIGHT_LINE,
        ])->assertStatus(422)->assertJsonValidationErrorFor('useful_life_months');
    }

    public function test_depreciation_run_is_queued_and_returns_a_job_handle(): void
    {
        Queue::fake();

        $this->postJson("/api/v1/entities/{$this->entity->id}/assets/depreciation-run", ['period_date' => '2026-06-01'])
            ->assertStatus(202)
            ->assertJsonPath('data.type', 'depreciation.run')
            ->assertJsonPath('data.status', JobStatus::STATUS_QUEUED);

        Queue::assertPushed(RunDepreciationJob::class);
    }

    public function test_dispose_an_asset_via_api(): void
    {
        $asset = Asset::factory()->create([
            'entity_id' => $this->entity->id,
            'asset_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'depreciation_expense_account_id' => $this->account(Account::TYPE_EXPENSE)->id,
            'accumulated_depreciation_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'cost' => '1000000.00',
            'accumulated_depreciation' => '600000.00',
        ]);

        $this->postJson("/api/v1/assets/{$asset->id}/dispose", [
            'disposal_date' => '2026-06-20',
            'proceeds' => '500000',
            'proceeds_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'gain_loss_account_id' => $this->account(Account::TYPE_REVENUE)->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.gain_loss', '100000.00')
            ->assertJsonPath('data.asset.status', Asset::STATUS_DISPOSED);
    }
}
