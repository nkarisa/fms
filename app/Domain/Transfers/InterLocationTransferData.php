<?php

namespace App\Domain\Transfers;

use App\Models\Entity;

/**
 * Input for initiating an inter-location transfer. Account ids identify the
 * source's cash and inter-company "Due-from" control accounts.
 */
class InterLocationTransferData
{
    public function __construct(
        public Entity $source,
        public Entity $destination,
        public string $amount,
        public string $date,
        public int $sourceCashAccountId,
        public int $sourceDueFromAccountId,
        public ?string $description = null,
        public ?int $userId = null,
    ) {}
}
