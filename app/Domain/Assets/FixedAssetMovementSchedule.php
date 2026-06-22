<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use App\Models\DepreciationEntry;

/**
 * Fixed-asset movement schedule (FR-AST-6) — the supporting note for the
 * statements: cost held at period end, additions and disposals in the period,
 * depreciation charged in the period, and closing net book value.
 */
class FixedAssetMovementSchedule
{
    /**
     * @return array{
     *   additions: string, disposals_cost: string, depreciation_charge: string,
     *   closing_cost: string, closing_accumulated_depreciation: string, closing_nbv: string
     * }
     */
    public function for(int $entityId, string $start, string $end): array
    {
        $additions = $this->sum(
            Asset::where('entity_id', $entityId)
                ->whereBetween('acquisition_date', [$start, $end])
                ->sum('cost')
        );

        $disposalsCost = $this->sum(
            Asset::where('entity_id', $entityId)
                ->whereBetween('disposed_on', [$start, $end])
                ->sum('cost')
        );

        $depreciationCharge = $this->sum(
            DepreciationEntry::whereBetween('period_date', [$start, $end])
                ->whereIn('asset_id', Asset::where('entity_id', $entityId)->select('id'))
                ->sum('amount')
        );

        // Assets held at period end: acquired on/before end and not disposed by end.
        $held = Asset::where('entity_id', $entityId)
            ->whereDate('acquisition_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('disposed_on')->orWhereDate('disposed_on', '>', $end));

        $closingCost = $this->sum((clone $held)->sum('cost'));
        $closingAccumulated = $this->sum((clone $held)->sum('accumulated_depreciation'));

        return [
            'additions' => $additions,
            'disposals_cost' => $disposalsCost,
            'depreciation_charge' => $depreciationCharge,
            'closing_cost' => $closingCost,
            'closing_accumulated_depreciation' => $closingAccumulated,
            'closing_nbv' => bcsub($closingCost, $closingAccumulated, 2),
        ];
    }

    private function sum(int|float|string|null $value): string
    {
        return number_format((float) ($value ?? 0), 2, '.', '');
    }
}
