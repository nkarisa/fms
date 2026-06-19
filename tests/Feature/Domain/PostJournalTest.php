<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounting\Exceptions\PostingException;
use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Domain\Entities\EntityContext;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\FiscalYear;
use App\Models\Journal;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PostJournalTest extends TestCase
{
    use RefreshDatabase;

    private Entity $entity;

    private Account $cash;

    private Account $offering;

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

        $fy = FiscalYear::factory()->create(['entity_id' => $this->entity->id]);
        AccountingPeriod::factory()->create(['fiscal_year_id' => $fy->id]);

        $this->cash = Account::factory()->type(Account::TYPE_ASSET)->create(['organisation_id' => $org->id]);
        $this->offering = Account::factory()->type(Account::TYPE_REVENUE)->create(['organisation_id' => $org->id]);
    }

    private function postEntry(array $lines, string $date = '2026-06-15'): Journal
    {
        return app(PostJournal::class)->handle(new PostJournalData(
            entity: $this->entity,
            journalDate: $date,
            lines: $lines,
        ));
    }

    public function test_posts_a_balanced_journal_with_entity_currency_and_audit(): void
    {
        $journal = $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '500000'),
            new JournalLineInput(accountId: $this->offering->id, credit: '500000'),
        ]);

        $this->assertSame(Journal::STATUS_POSTED, $journal->status);
        $this->assertSame('UGX', $journal->currency_code);
        $this->assertSame($this->entity->id, $journal->entity_id);
        $this->assertCount(2, $journal->lines);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'journal.posted',
            'auditable_id' => $journal->id,
        ]);
    }

    public function test_rejects_an_unbalanced_journal(): void
    {
        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('unbalanced');

        $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '500000'),
            new JournalLineInput(accountId: $this->offering->id, credit: '400000'),
        ]);
    }

    public function test_rejects_posting_into_a_closed_period(): void
    {
        AccountingPeriod::query()->update(['status' => AccountingPeriod::STATUS_CLOSED]);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('closed');

        $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '100'),
            new JournalLineInput(accountId: $this->offering->id, credit: '100'),
        ]);
    }

    public function test_rejects_a_date_with_no_period(): void
    {
        $this->expectException(PostingException::class);

        $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '100'),
            new JournalLineInput(accountId: $this->offering->id, credit: '100'),
        ], date: '2030-01-01');
    }

    public function test_a_posted_journal_is_immutable(): void
    {
        $journal = $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '100'),
            new JournalLineInput(accountId: $this->offering->id, credit: '100'),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('immutable');

        $journal->update(['description' => 'tampered']);
    }

    public function test_a_posted_journal_cannot_be_deleted(): void
    {
        $journal = $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '100'),
            new JournalLineInput(accountId: $this->offering->id, credit: '100'),
        ]);

        $this->expectException(RuntimeException::class);
        $journal->delete();
    }

    public function test_entity_scope_hides_other_entities_journals(): void
    {
        $this->postEntry([
            new JournalLineInput(accountId: $this->cash->id, debit: '100'),
            new JournalLineInput(accountId: $this->offering->id, credit: '100'),
        ]);

        // Restrict the context to a different entity — our journal must vanish.
        $other = Entity::factory()->create(['organisation_id' => $this->entity->organisation_id]);
        app(EntityContext::class)->allow([$other->id]);

        $this->assertSame(0, Journal::count());

        // Unscoped reads (consolidation/HQ) still see it.
        $all = app(EntityContext::class)->runUnscoped(fn () => Journal::count());
        $this->assertSame(1, $all);
    }
}
