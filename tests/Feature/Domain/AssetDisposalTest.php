<?php

namespace Tests\Feature\Domain;

use App\Domain\Assets\DisposeAsset;
use App\Domain\Assets\FixedAssetMovementSchedule;
use App\Domain\Assets\RunDepreciation;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Asset;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetDisposalTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $org;

    private Entity $entity;

    private Account $cash;

    private Account $gainLoss;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true]]);

        $this->org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $this->entity = Entity::factory()->create(['organisation_id' => $this->org->id, 'transacting_currency_code' => 'USD']);

        $fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id, 'name' => '2026-06', 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);

        $this->cash = $this->account(Account::TYPE_ASSET);
        $this->gainLoss = $this->account(Account::TYPE_REVENUE);
    }

    private function account(string $type): Account
    {
        return Account::factory()->type($type)->create(['organisation_id' => $this->org->id]);
    }

    private function asset(array $overrides = []): Asset
    {
        return Asset::factory()->create(array_merge([
            'entity_id' => $this->entity->id,
            'asset_account_id' => $this->account(Account::TYPE_ASSET)->id,
            'depreciation_expense_account_id' => $this->account(Account::TYPE_EXPENSE)->id,
            'accumulated_depreciation_account_id' => $this->account(Account::TYPE_ASSET)->id,
        ], $overrides));
    }

    public function test_disposal_with_a_gain(): void
    {
        $asset = $this->asset(['cost' => '1000000.00', 'accumulated_depreciation' => '600000.00']);

        $result = app(DisposeAsset::class)->handle(
            $asset, '2026-06-20', proceeds: '500000.00',
            proceedsAccountId: $this->cash->id, gainLossAccountId: $this->gainLoss->id,
        );

        $this->assertSame('100000.00', $result['gain_loss']); // 500,000 − NBV 400,000
        $this->assertSame(Asset::STATUS_DISPOSED, $asset->fresh()->status);

        $journal = Journal::with('lines')->find($result['journal_id']);
        $this->assertEquals((float) $journal->totalDebit(), (float) $journal->totalCredit());
    }

    public function test_disposal_with_a_loss(): void
    {
        $asset = $this->asset(['cost' => '1000000.00', 'accumulated_depreciation' => '600000.00']);

        $result = app(DisposeAsset::class)->handle(
            $asset, '2026-06-20', proceeds: '300000.00',
            proceedsAccountId: $this->cash->id, gainLossAccountId: $this->gainLoss->id,
        );

        $this->assertSame('-100000.00', $result['gain_loss']); // 300,000 − NBV 400,000
    }

    public function test_movement_schedule(): void
    {
        $asset = $this->asset([
            'acquisition_date' => '2026-06-15', 'cost' => '1200000.00',
            'residual_value' => '0.00', 'useful_life_months' => 60,
        ]);
        app(RunDepreciation::class)->handle($asset, '2026-06-01');

        $schedule = app(FixedAssetMovementSchedule::class)->for($this->entity->id, '2026-06-01', '2026-06-30');

        $this->assertSame('1200000.00', $schedule['additions']);
        $this->assertSame('20000.00', $schedule['depreciation_charge']);
        $this->assertSame('0.00', $schedule['disposals_cost']);
        $this->assertSame('1200000.00', $schedule['closing_cost']);
        $this->assertSame('20000.00', $schedule['closing_accumulated_depreciation']);
        $this->assertSame('1180000.00', $schedule['closing_nbv']);
    }
}
