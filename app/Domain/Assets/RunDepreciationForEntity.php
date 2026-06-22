<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use App\Models\Entity;

/**
 * Charges a period of depreciation for every active asset in an entity. Returns
 * a summary; idempotent per asset/period via RunDepreciation.
 */
class RunDepreciationForEntity
{
    public function __construct(private RunDepreciation $runDepreciation) {}

    /**
     * @return array{assets_charged: int, total_amount: string}
     */
    public function handle(Entity $entity, string $periodDate, ?int $userId = null): array
    {
        $charged = 0;
        $total = '0.00';

        Asset::query()
            ->where('entity_id', $entity->id)
            ->where('status', Asset::STATUS_ACTIVE)
            ->each(function (Asset $asset) use ($periodDate, $userId, &$charged, &$total) {
                $entry = $this->runDepreciation->handle($asset, $periodDate, $userId);
                if ($entry) {
                    $charged++;
                    $total = bcadd($total, (string) $entry->amount, 2);
                }
            });

        return ['assets_charged' => $charged, 'total_amount' => $total];
    }
}
