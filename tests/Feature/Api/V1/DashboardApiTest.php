<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Dashboard\BuildDashboardSnapshot;
use App\Domain\Dashboard\Jobs\RefreshDashboardJob;
use App\Models\Currency;
use App\Models\Entity;
use App\Models\JobStatus;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        Currency::insert([['code' => 'USD', 'name' => 'US Dollar', 'minor_unit' => 2, 'is_active' => true]]);
        $org = Organisation::factory()->create(['base_currency_code' => 'USD']);
        $this->entity = Entity::factory()->create(['organisation_id' => $org->id, 'transacting_currency_code' => 'USD']);
    }

    public function test_dashboard_is_404_until_refreshed_then_serves_snapshot(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/entities/{$this->entity->id}/dashboard")->assertNotFound();

        app(BuildDashboardSnapshot::class)->forEntity($this->entity, '2026-06-30');

        $this->getJson("/api/v1/entities/{$this->entity->id}/dashboard")
            ->assertOk()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonStructure(['data' => ['metrics' => ['revenue_ytd', 'net_assets', 'approval_backlog']]]);
    }

    public function test_refresh_is_queued_and_returns_a_job_handle(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Queue::fake();

        $this->postJson("/api/v1/entities/{$this->entity->id}/dashboard/refresh")
            ->assertStatus(202)
            ->assertJsonPath('data.type', 'dashboard.refresh')
            ->assertJsonPath('data.status', JobStatus::STATUS_QUEUED);

        Queue::assertPushed(RefreshDashboardJob::class);
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->getJson("/api/v1/entities/{$this->entity->id}/dashboard")->assertUnauthorized();
    }
}
