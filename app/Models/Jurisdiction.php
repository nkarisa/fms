<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Jurisdiction extends Model
{
    use HasFactory;

    protected $fillable = ['country_id', 'region', 'name'];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(StatutoryProfile::class);
    }

    public function statutoryReturnDefinitions(): HasMany
    {
        return $this->hasMany(StatutoryReturnDefinition::class);
    }

    /** The profile version effective on the given date. */
    public function profileEffectiveOn(string $date): ?StatutoryProfile
    {
        return $this->profiles()
            ->whereDate('effective_date', '<=', $date)
            ->orderByDesc('effective_date')
            ->first();
    }
}
