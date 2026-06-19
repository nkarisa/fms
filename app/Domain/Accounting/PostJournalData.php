<?php

namespace App\Domain\Accounting;

use App\Models\Entity;

/**
 * Input for PostJournal. The currency defaults to the entity's transacting
 * currency when omitted.
 */
class PostJournalData
{
    /**
     * @param  JournalLineInput[]  $lines
     */
    public function __construct(
        public Entity $entity,
        public string $journalDate,
        public array $lines,
        public ?string $currencyCode = null,
        public string $type = 'general',
        public ?string $reference = null,
        public ?string $description = null,
        public ?int $userId = null,
    ) {}
}
