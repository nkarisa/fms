<?php

namespace App\Http\Controllers\Api\V1\Payroll;

use App\Domain\Async\StartsTrackedJob;
use App\Domain\Payroll\Jobs\RunPayrollJob;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\JobStatusResource;
use App\Http\Resources\V1\PayrollRunResource;
use App\Http\Resources\V1\PayslipResource;
use App\Models\Entity;
use App\Models\PayrollRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PayrollRunController extends Controller
{
    public function show(PayrollRun $payrollRun): PayrollRunResource
    {
        return new PayrollRunResource($payrollRun->load('payslips.employee'));
    }

    public function payslips(PayrollRun $payrollRun): AnonymousResourceCollection
    {
        return PayslipResource::collection(
            $payrollRun->payslips()->with(['employee', 'lines'])->get()
        );
    }

    /**
     * Queue a payroll run for the entity/period (long-running — NFR-5),
     * returning a job handle to poll.
     */
    public function store(Request $request, Entity $entity): JsonResponse
    {
        $data = $request->validate([
            'period_date' => ['required', 'date'],
            'salaries_expense_account_id' => ['required', 'integer', 'exists:accounts,id'],
            'net_pay_payable_account_id' => ['required', 'integer', 'exists:accounts,id'],
        ]);
        $userId = $request->user()->id;

        $status = StartsTrackedJob::run(
            type: 'payroll.run',
            userId: $userId,
            payload: ['entity_id' => $entity->id, 'period_date' => $data['period_date']],
            job: fn (string $id) => new RunPayrollJob(
                $id,
                $entity->id,
                $data['period_date'],
                $data['salaries_expense_account_id'],
                $data['net_pay_payable_account_id'],
                $userId,
            ),
        );

        return (new JobStatusResource($status))->response()->setStatusCode(202);
    }
}
