<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Reporting\ReportPeriod;
use App\Domain\Reporting\StatementOfFinancialPerformance;
use App\Domain\Reporting\StatementOfFinancialPosition;
use App\Domain\Reporting\TrialBalance;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use RefreshDatabase;

    private Entity $entity;

    private FiscalYear $fy;

    protected function setUp(): void
    {
        parent::setUp();

        Currency::insert([
            ['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'minor_unit' => 0, 'is_active' => true],
        ]);

        $org = Organisation::factory()->create();
        $this->entity = Entity::factory()->create([
            'organisation_id' => $org->id,
            'transacting_currency_code' => 'UGX',
        ]);
        $this->fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $this->fy->id]);

        $cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1000']);
        $offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id, 'code' => '4000']);
        $venue = Account::factory()->type(Account::TYPE_EXPENSE)->create(['organisation_id' => $org->id, 'code' => '5000']);

        // Offering 800,000 received; venue cost 300,000 paid.
        $this->postEntry([
            new JournalLineInput(accountId: $cash->id, debit: '800000'),
            new JournalLineInput(accountId: $offering->id, credit: '800000'),
        ]);
        $this->postEntry([
            new JournalLineInput(accountId: $venue->id, debit: '300000'),
            new JournalLineInput(accountId: $cash->id, credit: '300000'),
        ]);
    }

    private function postEntry(array $lines): void
    {
        app(PostJournal::class)->handle(new PostJournalData(
            entity: $this->entity,
            journalDate: '2026-06-15',
            lines: $lines,
        ));
    }

    public function test_trial_balance_is_balanced(): void
    {
        $tb = app(TrialBalance::class)->for([$this->entity->id]);

        $this->assertSame('1100000.00', $tb['total_debit']);
        $this->assertSame('1100000.00', $tb['total_credit']);
        $this->assertTrue($tb['balanced']);
    }

    public function test_financial_performance_surplus(): void
    {
        $sfp = app(StatementOfFinancialPerformance::class)->for([$this->entity->id], ReportPeriod::fiscalYear($this->fy));

        $this->assertSame('800000.00', $sfp['revenue']['total']);
        $this->assertSame('300000.00', $sfp['expenses']['total']);
        $this->assertSame('500000.00', $sfp['surplus_or_deficit']);
    }

    public function test_financial_position_balances(): void
    {
        $sfp = app(StatementOfFinancialPosition::class)->for([$this->entity->id], '2026-06-30');

        $this->assertSame('500000.00', $sfp['assets']['total']);          // cash
        $this->assertSame('0.00', $sfp['liabilities']['total']);
        $this->assertSame('500000.00', $sfp['net_assets']['accumulated_surplus']);
        $this->assertSame('500000.00', $sfp['net_assets']['total']);
        $this->assertTrue($sfp['balanced']);
    }

    public function test_only_posted_journals_appear_in_reports(): void
    {
        // A draft (unapproved) journal must not affect the trial balance.
        app(PostJournal::class)->draft(new PostJournalData(
            entity: $this->entity,
            journalDate: '2026-06-20',
            lines: [
                new JournalLineInput(accountId: Account::where('code', '5000')->first()->id, debit: '999999'),
                new JournalLineInput(accountId: Account::where('code', '1000')->first()->id, credit: '999999'),
            ],
        ));

        $tb = app(TrialBalance::class)->for([$this->entity->id]);
        $this->assertSame('1100000.00', $tb['total_debit']);
    }
}
