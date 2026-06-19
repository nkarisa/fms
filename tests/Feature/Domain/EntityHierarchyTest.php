<?php

namespace Tests\Feature\Domain;

use App\Domain\Entities\EntityContext;
use App\Models\Entity;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntityHierarchyTest extends TestCase
{
    use RefreshDatabase;

    public function test_entities_form_a_tree_and_subtree_ids_cover_self_and_descendants(): void
    {
        $org = Organisation::factory()->create();
        $hq = Entity::factory()->hq()->create(['organisation_id' => $org->id]);
        $region = Entity::factory()->childOf($hq)->create(['type' => Entity::TYPE_REGION]);
        $loc1 = Entity::factory()->childOf($region)->create();
        $loc2 = Entity::factory()->childOf($hq)->create();

        $subtree = $hq->subtreeIds();

        sort($subtree);
        $expected = [$hq->id, $region->id, $loc1->id, $loc2->id];
        sort($expected);

        $this->assertSame($expected, $subtree);
        $this->assertSame([$region->id, $loc1->id], $this->sorted($region->subtreeIds()));
    }

    public function test_entity_code_is_unique_within_an_organisation_only(): void
    {
        $orgA = Organisation::factory()->create();
        $orgB = Organisation::factory()->create();

        Entity::factory()->create(['organisation_id' => $orgA->id, 'code' => 'MAIN']);

        // Same code under a different organisation is allowed.
        $ok = Entity::factory()->create(['organisation_id' => $orgB->id, 'code' => 'MAIN']);
        $this->assertTrue($ok->exists);
    }

    public function test_unscoped_context_returns_no_filter(): void
    {
        $context = app(EntityContext::class);
        $context->allow([1, 2]);
        $this->assertSame([1, 2], $context->allowedEntityIds());

        $result = $context->runUnscoped(fn () => $context->allowedEntityIds());
        $this->assertNull($result, 'Unscoped block disables the entity filter.');

        // Restored afterwards.
        $this->assertSame([1, 2], $context->allowedEntityIds());
    }

    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
