<?php

namespace App\Models;

use App\Domain\Entities\BelongsToEntity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use BelongsToEntity, HasFactory;

    public const STATUS_COMPUTED = 'computed';

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'entity_id', 'period_date', 'status', 'currency_code',
        'total_gross', 'total_employee_deductions', 'total_employer_contributions',
        'total_net_pay', 'journal_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_date' => 'date',
            'total_gross' => 'decimal:2',
            'total_employee_deductions' => 'decimal:2',
            'total_employer_contributions' => 'decimal:2',
            'total_net_pay' => 'decimal:2',
        ];
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
