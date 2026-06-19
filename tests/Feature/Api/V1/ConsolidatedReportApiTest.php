<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConsolidatedReportApiTest extends TestCase
{
    use RefreshDatabase;

    private Entity $hq;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $this->hq = Entity::factory()->hq()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'USD']);
        $kampala = Entity::factory()->childOf($this->hq)->create(['transacting_currency_code' => 'UGX']);

        ExchangeRate::insert([
            ['base_currency_code' => 'USD', 'quote_currency_code' => 'UGX', 'rate_type' => 'closing', 'rate' => '4000', 'effective_date' => '2026-06-01', 'source' => 'manual'],
            ['base_currency_code' => 'USD', 'quote_currency_code' => 'UGX', 'rate_type' => 'average', 'rate' => '3750', 'effective_date' => '2026-06-01', 'source' => 'manual'],
        ]);

        $fy = FiscalYear::factory()->create(['entity_id' => $kampala->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);

        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1000']);
        $offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id, 'code' => '4000']);

        app(PostJournal::class)->handle(new PostJournalData(
            entity: $kampala,
            journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $cash->id, debit: '800000'),
                new JournalLineInput(accountId: $offering->id, credit: '800000'),
            ],
        ));

        Sanctum::actingAs(User::factory()->create());
    }

    public function test_consolidated_position_endpoint_returns_usd_and_balances(): void
    {
        $this->getJson("/api/v1/entities/{$this->hq->id}/reports/consolidated/financial-position?as_of=2026-06-30")
            ->assertOk()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.assets', '200.00')   // 800,000 / 4000
            ->assertJsonPath('data.balanced', true);
    }

    public function test_consolidated_performance_endpoint(): void
    {
        $this->getJson("/api/v1/entities/{$this->hq->id}/reports/consolidated/financial-performance?start=2026-06-01&end=2026-06-30")
            ->assertOk()
            ->assertJsonPath('data.revenue', '213.33')   // 800,000 / 3750
            ->assertJsonPath('data.currency', 'USD');
    }
}
