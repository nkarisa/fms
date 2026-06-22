<?php

namespace App\Domain\Accounting;

use App\Domain\Accounting\Exceptions\PostingException;
use App\Models\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Corrects a posted journal with a reversing entry (FR-ACC-6 — posted records are
 * never edited/deleted). Creates a mirror journal with debits/credits swapped,
 * posts it, and marks the original as reversed. Inter-company flags, cost centers
 * and funds are preserved on the reversal.
 */
class ReverseJournal
{
    public function __construct(private PostJournal $postJournal) {}

    public function handle(Journal $journal, ?int $userId = null, ?string $reason = null): Journal
    {
        if (! $journal->isPosted()) {
            throw new PostingException('Only a posted journal can be reversed.');
        }

        return DB::transaction(function () use ($journal, $userId, $reason) {
            $lines = $journal->lines->map(fn ($line) => new JournalLineInput(
                accountId: $line->account_id,
                debit: (string) $line->credit,   // swap
                credit: (string) $line->debit,
                fundId: $line->fund_id,
                costCenterId: $line->cost_center_id,
                rateToBase: (string) $line->rate_to_base,
                description: 'Reversal',
                isIntercompany: (bool) $line->is_intercompany,
                counterpartyEntityId: $line->counterparty_entity_id,
            ))->all();

            $draft = $this->postJournal->draft(new PostJournalData(
                entity: $journal->entity,
                journalDate: $journal->journal_date->toDateString(),
                lines: $lines,
                currencyCode: $journal->currency_code,
                type: 'reversal',
                reference: 'Reversal of #'.$journal->id,
                description: $reason ?? ('Reversal of journal #'.$journal->id),
                userId: $userId,
            ));

            $draft->reverses_journal_id = $journal->id;
            $draft->save();

            $reversing = $this->postJournal->post($draft, $userId);

            $journal->update(['status' => Journal::STATUS_REVERSED]);

            return $reversing;
        });
    }
}
