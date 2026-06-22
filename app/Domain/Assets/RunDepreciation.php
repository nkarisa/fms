<?php

namespace App\Domain\Assets;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Models\Asset;
use App\Models\DepreciationEntry;
use Illuminate\Support\Facades\DB;

/**
 * Charges one period of depreciation for a single asset (FR-AST-3):
 * Dr Depreciation Expense / Cr Accumulated Depreciation, through the
 * approval-gated PostJournal engine. Idempotent — a period already charged for
 * the asset is skipped (returns null). The asset register (sub-ledger) tracks
 * accumulated depreciation; the GL journal is a draft until approved.
 */
class RunDepreciation
{
    public function __construct(
        private DepreciationCalculator $calculator,
        private PostJournal $postJournal,
    ) {}

    public function handle(Asset $asset, string $periodDate, ?int $userId = null): ?DepreciationEntry
    {
        if (! $asset->isActive()) {
            return null;
        }

        // Idempotency: never charge the same period twice.
        if ($asset->depreciationEntries()->whereDate('period_date', $periodDate)->exists()) {
            return null;
        }

        $charge = $this->calculator->chargeFor($asset);
        if (bccomp($charge, '0', 2) <= 0) {
            return null;
        }

        return DB::transaction(function () use ($asset, $periodDate, $charge, $userId) {
            $journal = $this->postJournal->draft(new PostJournalData(
                entity: $asset->entity,
                journalDate: $periodDate,
                type: 'depreciation',
                description: "Depreciation — {$asset->code} {$asset->name}",
                userId: $userId,
                lines: [
                    new JournalLineInput(
                        accountId: $asset->depreciation_expense_account_id,
                        debit: $charge,
                        fundId: $asset->fund_id,
                        costCenterId: $asset->cost_center_id,
                    ),
                    new JournalLineInput(
                        accountId: $asset->accumulated_depreciation_account_id,
                        credit: $charge,
                        fundId: $asset->fund_id,
                        costCenterId: $asset->cost_center_id,
                    ),
                ],
            ));

            $entry = $asset->depreciationEntries()->create([
                'period_date' => $periodDate,
                'amount' => $charge,
                'journal_id' => $journal->id,
            ]);

            $asset->update([
                'accumulated_depreciation' => bcadd((string) $asset->accumulated_depreciation, $charge, 2),
            ]);

            return $entry;
        });
    }
}
