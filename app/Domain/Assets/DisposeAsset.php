<?php

namespace App\Domain\Assets;

use App\Domain\Accounting\JournalLineInput;
use App\Domain\Accounting\PostJournal;
use App\Domain\Accounting\PostJournalData;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Disposes an asset (FR-AST-4): removes cost and accumulated depreciation, books
 * the proceeds, and recognises the gain or loss on disposal
 * (gain/loss = proceeds − net book value). Posts through the approval-gated
 * engine; marks the asset disposed.
 */
class DisposeAsset
{
    public function __construct(private PostJournal $postJournal) {}

    /**
     * @return array{journal_id: int, gain_loss: string}
     */
    public function handle(
        Asset $asset,
        string $disposalDate,
        string $proceeds,
        int $proceedsAccountId,
        int $gainLossAccountId,
        ?User $actor = null,
    ): array {
        if (! $asset->isActive()) {
            throw new RuntimeException('Asset is already disposed.');
        }

        $cost = (string) $asset->cost;
        $accumulated = (string) $asset->accumulated_depreciation;
        // gain (>0) or loss (<0) = proceeds + accumulated − cost.
        $gainLoss = bcsub(bcadd($proceeds, $accumulated, 2), $cost, 2);

        $lines = [];
        if (bccomp($proceeds, '0', 2) > 0) {
            $lines[] = new JournalLineInput(accountId: $proceedsAccountId, debit: $proceeds, costCenterId: $asset->cost_center_id, fundId: $asset->fund_id);
        }
        if (bccomp($accumulated, '0', 2) > 0) {
            $lines[] = new JournalLineInput(accountId: $asset->accumulated_depreciation_account_id, debit: $accumulated, costCenterId: $asset->cost_center_id, fundId: $asset->fund_id);
        }
        // Remove the asset at cost.
        $lines[] = new JournalLineInput(accountId: $asset->asset_account_id, credit: $cost, costCenterId: $asset->cost_center_id, fundId: $asset->fund_id);

        if (bccomp($gainLoss, '0', 2) > 0) {
            $lines[] = new JournalLineInput(accountId: $gainLossAccountId, credit: $gainLoss, costCenterId: $asset->cost_center_id, fundId: $asset->fund_id);
        } elseif (bccomp($gainLoss, '0', 2) < 0) {
            $lines[] = new JournalLineInput(accountId: $gainLossAccountId, debit: bcmul($gainLoss, '-1', 2), costCenterId: $asset->cost_center_id, fundId: $asset->fund_id);
        }

        return DB::transaction(function () use ($asset, $disposalDate, $lines, $actor, $gainLoss) {
            $journal = $this->postJournal->draft(new PostJournalData(
                entity: $asset->entity,
                journalDate: $disposalDate,
                type: 'disposal',
                description: "Disposal — {$asset->code} {$asset->name}",
                userId: $actor?->id,
                lines: $lines,
            ));

            $asset->update(['status' => Asset::STATUS_DISPOSED, 'disposed_on' => $disposalDate]);

            return ['journal_id' => $journal->id, 'gain_loss' => $gainLoss];
        });
    }
}
