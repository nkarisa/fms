<?php

namespace App\Domain\Transfers;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Models\InterLocationTransfer;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The receiving location accepts a transfer (FR-IGT-4), posting the DESTINATION
 * leg (Dr Cash, Cr Due-to-source) and marking the transfer accepted. Until this
 * runs, the destination leg does not exist and is not reportable.
 */
class AcceptInterLocationTransfer
{
    public function __construct(private PostJournal $postJournal) {}

    public function handle(
        InterLocationTransfer $transfer,
        int $destinationCashAccountId,
        int $destinationDueToAccountId,
        ?User $acceptedBy = null,
    ): InterLocationTransfer {
        if (! $transfer->isPendingAcceptance()) {
            throw new TransferException('This transfer is not awaiting acceptance.');
        }

        $date = Journal::findOrFail($transfer->source_journal_id)->journal_date->toDateString();

        return DB::transaction(function () use ($transfer, $destinationCashAccountId, $destinationDueToAccountId, $acceptedBy, $date) {
            $destinationJournal = $this->postJournal->handle(new PostJournalData(
                entity: $transfer->destinationEntity,
                journalDate: $date,
                type: 'transfer',
                description: $transfer->description,
                userId: $acceptedBy?->id,
                lines: [
                    new JournalLineInput(accountId: $destinationCashAccountId, debit: $transfer->destination_amount),
                    new JournalLineInput(
                        accountId: $destinationDueToAccountId,
                        credit: $transfer->destination_amount,
                        isIntercompany: true,
                        counterpartyEntityId: $transfer->source_entity_id,
                    ),
                ],
            ));

            $transfer->update([
                'status' => InterLocationTransfer::STATUS_ACCEPTED,
                'destination_journal_id' => $destinationJournal->id,
                'accepted_by' => $acceptedBy?->id,
                'accepted_at' => now(),
            ]);

            return $transfer->refresh();
        });
    }
}
