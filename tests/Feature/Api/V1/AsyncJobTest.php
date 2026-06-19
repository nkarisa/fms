<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Async\Jobs\ExampleEchoJob;
use App\Domain\Async\StartsTrackedJob;
use App\Models\JobStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AsyncJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_starting_a_tracked_job_creates_a_queued_status_and_dispatches(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $status = StartsTrackedJob::run(
            type: 'example.echo',
            userId: $user->id,
            job: fn (string $id) => new ExampleEchoJob($id, 'hello'),
        );

        $this->assertSame(JobStatus::STATUS_QUEUED, $status->status);
        Queue::assertPushed(ExampleEchoJob::class);
    }

    public function test_running_the_job_completes_the_status(): void
    {
        $user = User::factory()->create();
        $status = StartsTrackedJob::run(
            type: 'example.echo',
            userId: $user->id,
            job: fn (string $id) => new ExampleEchoJob($id, 'hello'),
        );

        // Run synchronously to assert the completion path.
        (new ExampleEchoJob($status->id, 'hello'))->handle();

        $status->refresh();
        $this->assertSame(JobStatus::STATUS_COMPLETED, $status->status);
        $this->assertSame(100, $status->progress);
        $this->assertSame(['echo' => 'hello'], $status->result);
    }

    public function test_client_can_poll_its_own_job_status(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $status = JobStatus::create([
            'type' => 'example.echo',
            'user_id' => $user->id,
            'status' => JobStatus::STATUS_PROCESSING,
            'progress' => 42,
        ]);

        $this->getJson("/api/v1/jobs/{$status->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.progress', 42);
    }

    public function test_client_cannot_poll_another_users_job(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $othersJob = JobStatus::create([
            'type' => 'example.echo',
            'user_id' => User::factory()->create()->id,
            'status' => JobStatus::STATUS_PROCESSING,
        ]);

        $this->getJson("/api/v1/jobs/{$othersJob->id}")->assertForbidden();
    }
}
