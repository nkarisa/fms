<?php

namespace App\Domain\Reporting;

use App\Domain\Storage\StoreDocument;
use App\Models\Document;
use App\Models\Entity;

/**
 * Exports an entity's trial balance to a CSV document on the configured storage
 * backend (FR — exports run async on the queue and write to the document
 * backend). Returns the stored Document.
 */
class ExportTrialBalance
{
    public function __construct(
        private TrialBalance $trialBalance,
        private StoreDocument $storeDocument,
    ) {}

    public function handle(Entity $entity, ?string $asOf = null, ?int $userId = null): Document
    {
        $asOf ??= now()->toDateString();
        $report = $this->trialBalance->for([$entity->id], ReportPeriod::asOf($asOf));

        return $this->storeDocument->handle(
            documentable: $entity,
            contents: $this->toCsv($report),
            originalName: "trial-balance-{$entity->id}-{$asOf}.csv",
            mimeType: 'text/csv',
            entityId: $entity->id,
            userId: $userId,
        );
    }

    /**
     * @param  array{rows: array<int, array<string,string>>, total_debit: string, total_credit: string, balanced: bool}  $report
     */
    private function toCsv(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['Code', 'Account', 'Type', 'Debit', 'Credit']);

        foreach ($report['rows'] as $row) {
            fputcsv($handle, [$row['code'], $row['name'], $row['type'], $row['debit'], $row['credit']]);
        }

        fputcsv($handle, ['', '', 'TOTAL', $report['total_debit'], $report['total_credit']]);

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
