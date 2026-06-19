<?php

namespace App\Domain\Approvals;

use App\Models\ApprovalStage;
use App\Models\ApprovalStageActor;
use App\Models\ApprovalWorkflow;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Seeds the default, admin-adjustable approval workflow for a record type
 * (FR-APR-14): Location Head -> Treasurer -> HQ Final Approval, single actor per
 * stage, no self-approval. Origination is the act of submitting.
 */
class BuildDefaultWorkflow
{
    public const ROLE_LOCATION_HEAD = 'Location Head';

    public const ROLE_TREASURER = 'Treasurer';

    public const ROLE_HQ_FINAL = 'HQ Final Approver';

    public function forOrganisation(Organisation $organisation, string $recordType = 'journal'): ApprovalWorkflow
    {
        foreach ([self::ROLE_LOCATION_HEAD, self::ROLE_TREASURER, self::ROLE_HQ_FINAL] as $role) {
            Role::findOrCreate($role);
        }

        return DB::transaction(function () use ($organisation, $recordType) {
            $workflow = ApprovalWorkflow::create([
                'organisation_id' => $organisation->id,
                'record_type' => $recordType,
                'name' => 'Default '.ucfirst($recordType).' Approval',
                'version' => 1,
                'is_active' => true,
            ]);

            $stages = [
                [1, 'Location Review', self::ROLE_LOCATION_HEAD],
                [2, 'Treasury', self::ROLE_TREASURER],
                [3, 'Final Approval', self::ROLE_HQ_FINAL],
            ];

            foreach ($stages as [$position, $name, $role]) {
                $stage = ApprovalStage::create([
                    'approval_workflow_id' => $workflow->id,
                    'position' => $position,
                    'name' => $name,
                    'rule' => ApprovalStage::RULE_SINGLE,
                    'allow_self_approval' => false,
                ]);

                $stage->actors()->create([
                    'actor_type' => ApprovalStageActor::TYPE_ROLE,
                    'actor_value' => $role,
                ]);
            }

            return $workflow->load('stages.actors');
        });
    }
}
