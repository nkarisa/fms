<?php

namespace App\Http\Resources\V1;

use App\Models\PayrollRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PayrollRun
 */
class PayrollRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entity_id' => $this->entity_id,
            'period_date' => $this->period_date?->toDateString(),
            'status' => $this->status,
            'currency' => $this->currency_code,
            'total_gross' => $this->total_gross,
            'total_employee_deductions' => $this->total_employee_deductions,
            'total_employer_contributions' => $this->total_employer_contributions,
            'total_net_pay' => $this->total_net_pay,
            'journal_id' => $this->journal_id,
            'payslips' => PayslipResource::collection($this->whenLoaded('payslips')),
        ];
    }
}
