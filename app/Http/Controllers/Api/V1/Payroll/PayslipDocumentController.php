<?php

namespace App\Http\Controllers\Api\V1\Payroll;

use App\Domain\Payroll\GeneratePayslipDocument;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\DocumentResource;
use App\Models\Payslip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayslipDocumentController extends Controller
{
    /** Generate and store the payslip document on the configured backend. */
    public function store(Request $request, Payslip $payslip, GeneratePayslipDocument $generator): JsonResponse
    {
        $document = $generator->handle($payslip, $request->user()->id);

        return (new DocumentResource($document))->response()->setStatusCode(201);
    }
}
