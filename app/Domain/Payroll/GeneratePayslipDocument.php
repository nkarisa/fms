<?php

namespace App\Domain\Payroll;

use App\Domain\Storage\StoreDocument;
use App\Models\Document;
use App\Models\Payslip;

/**
 * Renders a payslip and stores it as a document on the configured backend
 * (FR-PAY-6). Output is HTML here; swap the render step for a PDF renderer
 * (e.g. dompdf) without changing storage — the artifact still flows through
 * StoreDocument to the active backend.
 */
class GeneratePayslipDocument
{
    public function __construct(private StoreDocument $storeDocument) {}

    public function handle(Payslip $payslip, ?int $userId = null): Document
    {
        $payslip->loadMissing(['employee', 'lines', 'payrollRun']);

        return $this->storeDocument->handle(
            documentable: $payslip,
            contents: $this->render($payslip),
            originalName: "payslip-{$payslip->id}.html",
            mimeType: 'text/html',
            entityId: $payslip->payrollRun->entity_id,
            userId: $userId,
        );
    }

    private function render(Payslip $payslip): string
    {
        $rows = $payslip->lines
            ->map(fn ($l) => "<tr><td>{$l->label}</td><td style=\"text-align:right\">{$l->amount}</td></tr>")
            ->implode('');

        return <<<HTML
            <!doctype html><html><body>
            <h1>Payslip</h1>
            <p>{$payslip->employee->fullName()} — {$payslip->currency_code}</p>
            <table>{$rows}</table>
            <p><strong>Net pay: {$payslip->net_pay}</strong></p>
            </body></html>
            HTML;
    }
}
