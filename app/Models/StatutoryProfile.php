<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StatutoryProfile extends Model
{
    use HasFactory;

    protected $fillable = ['jurisdiction_id', 'name', 'effective_date'];

    protected function casts(): array
    {
        return ['effective_date' => 'date'];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(StatutoryComponent::class)->orderBy('pipeline_order');
    }
}
