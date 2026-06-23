<?php

namespace App\Domain\Payroll;

use App\Domain\Documents\PdfRenderer;
use App\Domain\Storage\StoreDocument;
use App\Models\Document;
use App\Models\Payslip;

/**
 * Renders a payslip to PDF and stores it on the configured backend (FR-PAY-6).
 */
class GeneratePayslipDocument
{
    public function __construct(
        private StoreDocument $storeDocument,
        private PdfRenderer $pdf,
    ) {}

    public function handle(Payslip $payslip, ?int $userId = null): Document
    {
        $payslip->loadMissing(['employee', 'lines', 'payrollRun']);

        $pdf = $this->pdf->renderView('pdf.payslip', [
            'employeeName' => $payslip->employee->fullName(),
            'currency' => $payslip->currency_code,
            'period' => $payslip->payrollRun->period_date?->toDateString(),
            'lines' => $payslip->lines->map(fn ($l) => ['label' => $l->label, 'amount' => $l->amount, 'type' => $l->type])->all(),
        ]);

        return $this->storeDocument->handle(
            documentable: $payslip,
            contents: $pdf,
            originalName: "payslip-{$payslip->id}.pdf",
            mimeType: 'application/pdf',
            entityId: $payslip->payrollRun->entity_id,
            userId: $userId,
        );
    }
}
