<?php

namespace App\Domain\Transfers;

use App\Domain\Accounting\ReverseJournal;
use App\Models\InterLocationTransfer;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The receiving location rejects a pending transfer (FR-IGT-4). The already-posted
 * source leg is reversed (so no leg remains posted) and the transfer is marked
 * rejected. The destination leg never posts.
 */
class RejectInterLocationTransfer
{
    public function __construct(private ReverseJournal $reverseJournal) {}

    public function handle(InterLocationTransfer $transfer, ?User $actor = null, ?string $reason = null): InterLocationTransfer
    {
        if (! $transfer->isPendingAcceptance()) {
            throw new TransferException('This transfer is not awaiting acceptance.');
        }

        return DB::transaction(function () use ($transfer, $actor, $reason) {
            if ($transfer->source_journal_id) {
                $this->reverseJournal->handle(
                    Journal::findOrFail($transfer->source_journal_id),
                    $actor?->id,
                    $reason ?? 'Inter-location transfer rejected by destination.',
                );
            }

            $transfer->update([
                'status' => InterLocationTransfer::STATUS_REJECTED,
                'accepted_by' => $actor?->id,
                'accepted_at' => now(),
            ]);

            return $transfer->refresh();
        });
    }
}
