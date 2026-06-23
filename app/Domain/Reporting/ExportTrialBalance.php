<?php

namespace App\Domain\Reporting;

use App\Domain\Documents\PdfRenderer;
use App\Domain\Storage\StoreDocument;
use App\Models\Document;
use App\Models\Entity;

/**
 * Exports an entity's trial balance to the configured storage backend as CSV or
 * PDF. Runs async on the queue and writes to the document backend.
 */
class ExportTrialBalance
{
    public const FORMAT_CSV = 'csv';

    public const FORMAT_PDF = 'pdf';

    public function __construct(
        private TrialBalance $trialBalance,
        private StoreDocument $storeDocument,
        private PdfRenderer $pdf,
    ) {}

    public function handle(Entity $entity, ?string $asOf = null, string $format = self::FORMAT_CSV, ?int $userId = null): Document
    {
        $asOf ??= now()->toDateString();
        $report = $this->trialBalance->for([$entity->id], ReportPeriod::asOf($asOf));
        $currency = $entity->transacting_currency_code ?? $entity->organisation->base_currency_code;

        [$contents, $mime, $ext] = $format === self::FORMAT_PDF
            ? [$this->toPdf($entity, $report, $asOf, $currency), 'application/pdf', 'pdf']
            : [$this->toCsv($report), 'text/csv', 'csv'];

        return $this->storeDocument->handle(
            documentable: $entity,
            contents: $contents,
            originalName: "trial-balance-{$entity->id}-{$asOf}.{$ext}",
            mimeType: $mime,
            entityId: $entity->id,
            userId: $userId,
        );
    }

    /**
     * @param  array{rows: array<int, array<string,string>>, total_debit: string, total_credit: string}  $report
     */
    private function toPdf(Entity $entity, array $report, string $asOf, string $currency): string
    {
        return $this->pdf->renderView('pdf.trial-balance', [
            'entityName' => $entity->name,
            'asOf' => $asOf,
            'currency' => $currency,
            'report' => $report,
        ]);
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
