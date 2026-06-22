<?php

namespace App\Http\Resources\V1;

use App\Models\Payslip;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payslip
 */
class PayslipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee' => [
                'id' => $this->employee_id,
                'name' => $this->whenLoaded('employee', fn () => $this->employee->fullName()),
            ],
            'currency' => $this->currency_code,
            'gross' => $this->gross,
            'total_employee_deductions' => $this->total_employee_deductions,
            'total_employer_contributions' => $this->total_employer_contributions,
            'net_pay' => $this->net_pay,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => [
                'type' => $l->type,
                'code' => $l->code,
                'label' => $l->label,
                'base' => $l->base,
                'amount' => $l->amount,
                'trace' => $l->trace,
            ])),
        ];
    }
}
