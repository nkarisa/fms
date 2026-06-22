<?php

namespace App\Domain\Accounting;

/**
 * One proposed journal line. Exactly one of debit/credit is positive; amounts
 * are strings to keep money out of floats.
 */
class JournalLineInput
{
    public function __construct(
        public int $accountId,
        public string $debit = '0',
        public string $credit = '0',
        public ?int $fundId = null,
        public ?int $costCenterId = null,
        public string $rateToBase = '1',
        public ?string $description = null,
        public bool $isIntercompany = false,
        public ?int $counterpartyEntityId = null,
    ) {}
}
