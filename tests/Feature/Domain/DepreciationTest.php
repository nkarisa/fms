<?php

namespace Tests\Feature\Domain;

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

class DepreciationTest extends TestCase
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
        foreach (['06', '07', '08'] as $m) {
            AccountingPeriod::factory()->create([
                'fiscal_year_id' => $fy->id,
                'name' => "2026-{$m}",
                'start_date' => "2026-{$m}-01",
                'end_date' => "2026-{$m}-28",
            ]);
        }
    }

    private function asset(array $overrides = []): Asset
    {
        return Asset::factory()->create(array_merge([
            'entity_id' => $this->entity->id,
            'asset_account_id' => Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $this->org->id])->id,
            'depreciation_expense_account_id' => Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $this->org->id])->id,
            'accumulated_depreciation_account_id' => Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $this->org->id])->id,
        ], $overrides));
    }

    public function test_straight_line_charges_equal_monthly_amounts(): void
    {
        $asset = $this->asset(['cost' => '1200000.00', 'residual_value' => '0.00', 'useful_life_months' => 60]);

        $entry = app(RunDepreciation::class)->handle($asset, '2026-06-01');

        $this->assertSame('20000.00', $entry->amount);           // 1,200,000 / 60
        $this->assertSame('20000.00', $asset->fresh()->accumulated_depreciation);
        $this->assertSame('1180000.00', $asset->fresh()->netBookValue());

        // The GL journal is a draft (approval-gated) charging expense vs accumulated.
        $journal = Journal::find($entry->journal_id);
        $this->assertSame(Journal::STATUS_DRAFT, $journal->status);
        $this->assertEquals(20000.00, (float) $journal->totalDebit());
        $this->assertCount(2, $journal->lines);
    }

    public function test_depreciation_is_idempotent_per_period(): void
    {
        $asset = $this->asset(['cost' => '1200000.00', 'useful_life_months' => 60]);

        app(RunDepreciation::class)->handle($asset, '2026-06-01');
        $again = app(RunDepreciation::class)->handle($asset->fresh(), '2026-06-01');

        $this->assertNull($again);
        $this->assertSame('20000.00', $asset->fresh()->accumulated_depreciation);
        $this->assertSame(1, $asset->depreciationEntries()->count());
    }

    public function test_reducing_balance_charges_on_net_book_value(): void
    {
        $asset = $this->asset(['cost' => '1000000.00', 'residual_value' => '0.00'])
            ->fresh();
        $asset->update(['depreciation_method' => Asset::METHOD_REDUCING_BALANCE, 'useful_life_months' => null, 'reducing_balance_rate' => '0.240000']);

        $first = app(RunDepreciation::class)->handle($asset->fresh(), '2026-06-01');
        $second = app(RunDepreciation::class)->handle($asset->fresh(), '2026-07-01');

        $this->assertSame('20000.00', $first->amount);   // 1,000,000 * 0.24 / 12
        $this->assertSame('19600.00', $second->amount);  // 980,000 * 0.24 / 12
    }

    public function test_depreciation_never_exceeds_depreciable_base(): void
    {
        // Almost fully depreciated: base 1,200,000, already 1,190,000.
        $asset = $this->asset([
            'cost' => '1200000.00', 'residual_value' => '0.00',
            'useful_life_months' => 60, 'accumulated_depreciation' => '1190000.00',
        ]);

        $entry = app(RunDepreciation::class)->handle($asset, '2026-06-01');
        $this->assertSame('10000.00', $entry->amount);   // capped to remaining

        $exhausted = app(RunDepreciation::class)->handle($asset->fresh(), '2026-07-01');
        $this->assertNull($exhausted);                   // nothing left to charge
    }
}
