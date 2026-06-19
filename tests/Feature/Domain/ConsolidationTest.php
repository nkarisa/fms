<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Reporting\ConsolidatedStatements;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsolidationTest extends TestCase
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
        $this->hq = Entity::factory()->hq()->create([
            'organisation_id' => $org->id,
            'transacting_currency_code' => 'USD',
        ]);
        $kampala = Entity::factory()->childOf($this->hq)->create([
            'transacting_currency_code' => 'UGX',
        ]);

        // USD -> UGX: closing 4000, average 3750, effective from 2026-06-01.
        ExchangeRate::insert([
            ['base_currency_code' => 'USD', 'quote_currency_code' => 'UGX', 'rate_type' => 'closing', 'rate' => '4000', 'effective_date' => '2026-06-01', 'source' => 'manual'],
            ['base_currency_code' => 'USD', 'quote_currency_code' => 'UGX', 'rate_type' => 'average', 'rate' => '3750', 'effective_date' => '2026-06-01', 'source' => 'manual'],
        ]);

        $fy = FiscalYear::factory()->create(['entity_id' => $kampala->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);

        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1000']);
        $offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id, 'code' => '4000']);
        $venue = Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $org->id, 'code' => '5000']);

        // Kampala (UGX): offering 800,000 received, venue 300,000 paid.
        $post = fn (array $lines) => app(PostJournal::class)->handle(new PostJournalData(
            entity: $kampala, journalDate: '2026-06-15', lines: $lines,
        ));
        $post([
            new JournalLineInput(accountId: $cash->id, debit: '800000'),
            new JournalLineInput(accountId: $offering->id, credit: '800000'),
        ]);
        $post([
            new JournalLineInput(accountId: $venue->id, debit: '300000'),
            new JournalLineInput(accountId: $cash->id, credit: '300000'),
        ]);
    }

    public function test_consolidated_performance_translates_at_average_rate(): void
    {
        $sfp = app(ConsolidatedStatements::class)->financialPerformance($this->hq, '2026-06-01', '2026-06-30');

        $this->assertSame('USD', $sfp['currency']);
        $this->assertSame('213.33', $sfp['revenue']);   // 800,000 / 3750
        $this->assertSame('80.00', $sfp['expenses']);   // 300,000 / 3750
        $this->assertSame('133.33', $sfp['surplus_or_deficit']);
    }

    public function test_consolidated_position_balances_via_translation_reserve(): void
    {
        $sfp = app(ConsolidatedStatements::class)->financialPosition($this->hq, '2026-06-30');

        $this->assertSame('125.00', $sfp['assets']);                 // 500,000 / 4000 closing
        $this->assertSame('0.00', $sfp['liabilities']);
        $this->assertSame('133.33', $sfp['accumulated_surplus']);    // 500,000 / 3750 average
        $this->assertSame('-8.33', $sfp['translation_reserve']);     // balancing FCTR
        $this->assertSame('125.00', $sfp['net_assets']);
        $this->assertTrue($sfp['balanced']);
    }

    public function test_missing_rate_is_an_error(): void
    {
        ExchangeRate::query()->delete();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('exchange rate');

        app(ConsolidatedStatements::class)->financialPosition($this->hq, '2026-06-30');
    }
}
