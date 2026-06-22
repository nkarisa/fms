<?php

namespace App\Http\Resources\V1;

use App\Models\InterLocationTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin InterLocationTransfer
 */
class InterLocationTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'source_entity_id' => $this->source_entity_id,
            'destination_entity_id' => $this->destination_entity_id,
            'source' => [
                'amount' => $this->source_amount,
                'currency' => $this->source_currency_code,
            ],
            'destination' => [
                'amount' => $this->destination_amount,
                'currency' => $this->destination_currency_code,
            ],
            'description' => $this->description,
            'source_journal_id' => $this->source_journal_id,
            'destination_journal_id' => $this->destination_journal_id,
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
