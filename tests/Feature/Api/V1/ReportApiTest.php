<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Reporting\Jobs\ExportTrialBalanceJob;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportApiTest extends TestCase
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

        app(PostJournal::class)->handle(new PostJournalData(
            entity: $this->entity,
            journalDate: '2026-06-15',
            lines: [
                new JournalLineInput(accountId: $cash->id, debit: '800000'),
                new JournalLineInput(accountId: $offering->id, credit: '800000'),
            ],
        ));
    }

    public function test_trial_balance_endpoint(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/entities/{$this->entity->id}/reports/trial-balance")
            ->assertOk()
            ->assertJsonPath('data.balanced', true)
            ->assertJsonPath('data.total_debit', '800000.00');
    }

    public function test_financial_performance_endpoint(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/entities/{$this->entity->id}/reports/financial-performance?fiscal_year_id={$this->fy->id}")
            ->assertOk()
            ->assertJsonPath('data.revenue.total', '800000.00')
            ->assertJsonPath('data.surplus_or_deficit', '800000.00');
    }

    public function test_financial_position_endpoint(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/entities/{$this->entity->id}/reports/financial-position?as_of=2026-06-30")
            ->assertOk()
            ->assertJsonPath('data.assets.total', '800000.00')
            ->assertJsonPath('data.balanced', true);
    }

    public function test_financial_position_requires_as_of(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/entities/{$this->entity->id}/reports/financial-position")
            ->assertStatus(422);
    }

    public function test_reports_require_authentication(): void
    {
        $this->getJson("/api/v1/entities/{$this->entity->id}/reports/trial-balance")
            ->assertUnauthorized();
    }

    public function test_trial_balance_export_is_queued(): void
    {
        Queue::fake();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/v1/entities/{$this->entity->id}/reports/trial-balance/export")
            ->assertStatus(202)
            ->assertJsonPath('data.type', 'report.export.trial_balance');

        Queue::assertPushed(ExportTrialBalanceJob::class);
    }
}
