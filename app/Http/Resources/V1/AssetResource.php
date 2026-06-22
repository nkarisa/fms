<?php

namespace App\Http\Resources\V1;

use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Asset
 */
class AssetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entity_id' => $this->entity_id,
            'code' => $this->code,
            'name' => $this->name,
            'category' => $this->category,
            'acquisition_date' => $this->acquisition_date?->toDateString(),
            'cost' => $this->cost,
            'residual_value' => $this->residual_value,
            'accumulated_depreciation' => $this->accumulated_depreciation,
            'net_book_value' => $this->netBookValue(),
            'depreciation_method' => $this->depreciation_method,
            'useful_life_months' => $this->useful_life_months,
            'reducing_balance_rate' => $this->reducing_balance_rate,
            'status' => $this->status,
            'disposed_on' => $this->disposed_on?->toDateString(),
        ];
    }
}
