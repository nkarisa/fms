<?php

namespace App\Http\Resources\V1;

use App\Models\ApprovalRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApprovalRequest
 */
class ApprovalRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $stage = $this->whenLoaded('currentStage');

        return [
            'id' => $this->id,
            'status' => $this->status,
            'record_type' => $this->approvable_type,
            'record_id' => $this->approvable_id,
            'entity_id' => $this->entity_id,
            'current_stage' => $this->current_stage_id ? [
                'id' => $this->current_stage_id,
                'name' => $stage?->name,
                'rule' => $stage?->rule,
            ] : null,
            'originator' => $this->whenLoaded('originator', fn () => new UserResource($this->originator)),
            'actions' => ApprovalActionResource::collection($this->whenLoaded('actions')),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
