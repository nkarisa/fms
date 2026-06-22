<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayslipLine extends Model
{
    public const TYPE_EARNING = 'earning';

    public const TYPE_STATUTORY_EMPLOYEE = 'statutory_employee';

    public const TYPE_STATUTORY_EMPLOYER = 'statutory_employer';

    public const TYPE_NET = 'net';

    protected $fillable = [
        'payslip_id', 'statutory_component_id', 'type', 'code', 'label', 'base', 'amount', 'trace',
    ];

    protected function casts(): array
    {
        return [
            'base' => 'decimal:2',
            'amount' => 'decimal:2',
            'trace' => 'array',
        ];
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }
}
