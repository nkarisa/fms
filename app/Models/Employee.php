<?php

namespace App\Models;

use App\Domain\Entities\BelongsToEntity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Employee extends Model
{
    use BelongsToEntity, HasFactory;

    public const STATUS_ACTIVE = 'active';

    protected $fillable = [
        'entity_id', 'code', 'first_name', 'last_name', 'jurisdiction_id',
        'cost_center_id', 'gross_salary', 'hire_date', 'status',
    ];

    protected function casts(): array
    {
        return [
            'gross_salary' => 'decimal:2',
            'hire_date' => 'date',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /** Resolve tax jurisdiction: per-employee override, else the entity country's. */
    public function resolveJurisdiction(): ?Jurisdiction
    {
        if ($this->jurisdiction_id) {
            return $this->jurisdiction;
        }

        $countryId = $this->entity?->country_id;

        return $countryId ? Jurisdiction::where('country_id', $countryId)->whereNull('region')->first() : null;
    }
}
