<?php

namespace App\Http\Controllers\Api\V1\Payroll;

use App\Domain\Payroll\GenerateStatutoryReturn;
use App\Http\Controllers\Controller;
use App\Models\PayrollRun;
use App\Models\StatutoryReturnDefinition;
use Illuminate\Http\JsonResponse;

class StatutoryReturnController extends Controller
{
    /**
     * Generate a configured statutory return from a payroll run's data (FR-PAY-8).
     */
    public function generate(PayrollRun $payrollRun, StatutoryReturnDefinition $statutoryReturnDefinition, GenerateStatutoryReturn $generator): JsonResponse
    {
        return response()->json([
            'data' => $generator->handle($payrollRun, $statutoryReturnDefinition),
        ]);
    }
}
