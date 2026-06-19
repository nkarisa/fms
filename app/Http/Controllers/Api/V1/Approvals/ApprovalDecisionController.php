<?php

namespace App\Http\Controllers\Api\V1\Approvals;

use App\Domain\Approvals\DecideApproval;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Record an approve / reject / return decision on an approval request.
 */
class ApprovalDecisionController extends Controller
{
    public function __construct(private DecideApproval $decide) {}

    public function approve(Request $request, ApprovalRequest $approvalRequest): ApprovalRequestResource
    {
        $data = $this->validateDecision($request, commentRequired: false);

        return $this->run(fn () => $this->decide->approve($approvalRequest, $request->user(), $data['comment'] ?? null));
    }

    public function reject(Request $request, ApprovalRequest $approvalRequest): ApprovalRequestResource
    {
        $data = $this->validateDecision($request, commentRequired: true);

        return $this->run(fn () => $this->decide->reject($approvalRequest, $request->user(), $data['comment']));
    }

    public function returnForCorrection(Request $request, ApprovalRequest $approvalRequest): ApprovalRequestResource
    {
        $data = $this->validateDecision($request, commentRequired: true);

        return $this->run(fn () => $this->decide->returnForCorrection($approvalRequest, $request->user(), $data['comment']));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDecision(Request $request, bool $commentRequired): array
    {
        return $request->validate([
            'comment' => [$commentRequired ? 'required' : 'nullable', 'string', 'max:2000'],
        ]);
    }

    private function run(callable $decision): ApprovalRequestResource
    {
        try {
            $result = $decision();
        } catch (ApprovalException $e) {
            // Surface engine rule violations as validation errors.
            throw ValidationException::withMessages(['decision' => [$e->getMessage()]]);
        }

        return new ApprovalRequestResource(
            $result->load(['currentStage', 'originator'])
        );
    }
}
