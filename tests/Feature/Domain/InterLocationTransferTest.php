<?php

namespace Tests\Feature\Domain;

use App\Domain\Reporting\ConsolidatedStatements;
use App\Domain\Reporting\TrialBalance;
use App\Domain\Transfers\AcceptInterLocationTransfer;
use App\Domain\Transfers\InitiateInterLocationTransfer;
use App\Domain\Transfers\InterLocationTransferData;
use App\Domain\Transfers\RejectInterLocationTransfer;
use App\Domain\Transfers\TransferException;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\ExchangeRate;
use App\Models\FiscalYear;
use App\Models\InterLocationTransfer;
use App\Models\Journal;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterLocationTransferTest extends TestCase
{
    use RefreshDatabase;

    private Entity $hq;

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
        $this->hq = Entity::factory()->hq()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'USD']);
        $this->a = Entity::factory()->childOf($this->hq)->create(['transacting_currency_code' => 'UGX']);
        $this->b = Entity::factory()->childOf($this->hq)->create(['transacting_currency_code' => 'UGX']);

        ExchangeRate::insert([
            ['base_currency_code' => 'USD', 'quote_currency_code' => 'UGX', 'rate_type' => 'closing', 'rate' => '4000', 'effective_date' => '2026-06-01', 'source' => 'manual'],
            ['base_currency_code' => 'USD', 'quote_currency_code' => 'UGX', 'rate_type' => 'average', 'rate' => '3750', 'effective_date' => '2026-06-01', 'source' => 'manual'],
        ]);

        foreach ([$this->a, $this->b] as $entity) {
            $fy = FiscalYear::factory()->create(['entity_id' => $entity->id]);
            AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);
        }

        $this->cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1000']);
        $this->dueFrom = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id, 'code' => '1100']);
        $this->dueTo = Account::factory()->type(Account::TYPE_LIABILITY)->create(['organisation_id' => $org->id, 'code' => '2000']);
    }

    private function initiate(): InterLocationTransfer
    {
        return app(InitiateInterLocationTransfer::class)->handle(new InterLocationTransferData(
            source: $this->a,
            destination: $this->b,
            amount: '100000',
            date: '2026-06-15',
            sourceCashAccountId: $this->cash->id,
            sourceDueFromAccountId: $this->dueFrom->id,
            description: 'HQ support',
            userId: User::factory()->create()->id,
        ));
    }

    public function test_initiation_posts_source_leg_and_awaits_acceptance(): void
    {
        $transfer = $this->initiate();

        $this->assertSame(InterLocationTransfer::STATUS_PENDING_ACCEPTANCE, $transfer->status);
        $this->assertSame(Journal::STATUS_POSTED, Journal::find($transfer->source_journal_id)->status);
        $this->assertNull($transfer->destination_journal_id);

        // The Due-from line is flagged inter-company against the destination.
        $this->assertDatabaseHas('journal_lines', [
            'account_id' => $this->dueFrom->id,
            'is_intercompany' => true,
            'counterparty_entity_id' => $this->b->id,
            'debit' => '100000.00',
        ]);
    }

    public function test_acceptance_posts_destination_leg(): void
    {
        $transfer = $this->initiate();

        app(AcceptInterLocationTransfer::class)->handle(
            $transfer,
            destinationCashAccountId: $this->cash->id,
            destinationDueToAccountId: $this->dueTo->id,
            acceptedBy: User::factory()->create(),
        );

        $transfer->refresh();
        $this->assertSame(InterLocationTransfer::STATUS_ACCEPTED, $transfer->status);
        $this->assertSame(Journal::STATUS_POSTED, Journal::find($transfer->destination_journal_id)->status);
        $this->assertDatabaseHas('journal_lines', [
            'account_id' => $this->dueTo->id,
            'is_intercompany' => true,
            'counterparty_entity_id' => $this->a->id,
        ]);
    }

    public function test_rejection_reverses_the_source_leg(): void
    {
        $transfer = $this->initiate();
        $sourceJournalId = $transfer->source_journal_id;

        app(RejectInterLocationTransfer::class)->handle(
            $transfer, User::factory()->create(), 'Not expected'
        );

        $transfer->refresh();
        $this->assertSame(InterLocationTransfer::STATUS_REJECTED, $transfer->status);
        $this->assertSame(Journal::STATUS_REVERSED, Journal::find($sourceJournalId)->status);

        // Source entity nets to zero after reversal (Due-from cancelled).
        $tbA = app(TrialBalance::class)->for([$this->a->id]);
        $this->assertSame($tbA['total_debit'], $tbA['total_credit']);
        $dueFromRow = collect($tbA['rows'])->firstWhere('code', '1100');
        $this->assertSame('100000.00', $dueFromRow['debit']);   // original
        $this->assertSame('100000.00', $dueFromRow['credit']);  // reversal cancels it
    }

    public function test_cannot_accept_twice(): void
    {
        $transfer = $this->initiate();
        app(AcceptInterLocationTransfer::class)->handle($transfer, $this->cash->id, $this->dueTo->id);

        $this->expectException(TransferException::class);
        app(AcceptInterLocationTransfer::class)->handle($transfer->refresh(), $this->cash->id, $this->dueTo->id);
    }

    public function test_intra_group_balances_are_eliminated_on_consolidation(): void
    {
        $transfer = $this->initiate();
        app(AcceptInterLocationTransfer::class)->handle($transfer, $this->cash->id, $this->dueTo->id);

        // Source entity's own books still show the Due-from receivable.
        $tbA = app(TrialBalance::class)->for([$this->a->id]);
        $dueFromRow = collect($tbA['rows'])->firstWhere('code', '1100');
        $this->assertSame('100000.00', $dueFromRow['debit']);

        // Consolidated: Due-from/Due-to eliminated and cash nets to zero.
        $pos = app(ConsolidatedStatements::class)->financialPosition($this->hq, '2026-06-30');
        $this->assertSame('0.00', $pos['assets']);
        $this->assertSame('0.00', $pos['liabilities']);
        $this->assertTrue($pos['balanced']);
    }
}
