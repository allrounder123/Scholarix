<?php

namespace Tests\Feature;

use App\Jobs\DiscoverScholarshipsJob;
use App\Models\Scholarship;
use App\Models\ScholarshipDiscoveryRun;
use App\Models\User;
use App\Services\Scholarships\ScholarshipDiscoveryRunRecorder;
use App\Services\Scholarships\ScholarshipDiscoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $sourceCounter = 0;

    public function test_student_cannot_access_admin_dashboard_or_trigger_discovery(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)
            ->get(route('admin'))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('admin.scholarships.index'))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('admin.scholarships.create'))
            ->assertForbidden();

        $this->actingAs($student)
            ->post(route('admin.discovery.trigger'))
            ->assertForbidden();

        $this->assertSame(0, ScholarshipDiscoveryRun::query()->count());
    }

    public function test_admin_is_redirected_to_the_admin_dashboard_from_public_guest_pages(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)
            ->get(route('home'))
            ->assertRedirect(route('admin'));
    }

    public function test_registration_cannot_grant_administrator_role(): void
    {
        $this->post(route('register.store'), [
            'name' => 'New Student',
            'email' => 'new-student@example.test',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
            'role' => 'admin',
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseHas('users', [
            'email' => 'new-student@example.test',
            'role' => 'student',
        ]);
    }

    public function test_cli_command_promotes_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'initial-admin@example.test']);

        $this->artisan('scholarships:promote-admin', [
            'email' => '  INITIAL-ADMIN@example.test  ',
        ])->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => 'admin',
        ]);
    }

    public function test_admin_dashboard_uses_database_statistics_and_redacts_failed_job_errors(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        User::factory()->create();
        $this->createScholarship([
            'title' => 'Current Award',
            'application_deadline' => today()->addDays(20)->toDateString(),
        ]);
        $this->createScholarship([
            'title' => 'Expired Award',
            'application_deadline' => today()->subDay()->toDateString(),
            'status' => 'expired',
        ]);
        $this->createScholarship([
            'title' => 'Unverified Award',
            'country' => null,
            'verification_status' => 'unverified',
        ]);
        ScholarshipDiscoveryRun::query()->create([
            'requested_by' => $admin->id,
            'trigger' => 'command',
            'status' => 'succeeded',
            'started_at' => now()->subMinutes(5),
            'completed_at' => now()->subMinutes(4),
            'results' => 4,
            'created_count' => 1,
            'message' => 'Completed: 4 results.',
        ]);
        DB::table('failed_jobs')->insert([
            'uuid' => (string) str()->uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => DiscoverScholarshipsJob::class]),
            'exception' => "RuntimeException: API key=secret-value Authorization: Bearer secret-bearer\nStack trace omitted.",
            'failed_at' => now(),
        ]);
        config([
            'services.tavily.key' => null,
            'services.gemini.key' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin'))
            ->assertOk()
            ->assertViewHas('totalScholarships', 3)
            ->assertViewHas('activeScholarships', 1)
            ->assertViewHas('expiredScholarships', 1)
            ->assertViewHas('unverifiedOrIncomplete', 1)
            ->assertViewHas('totalUsers', 2)
            ->assertViewHas('studentUsers', 1)
            ->assertViewHas('adminUsers', 1)
            ->assertSee('Recent discovery logs')
            ->assertSee('Scholarix <span class="sh-admin-label">Admin</span>', false)
            ->assertSee('action="'.route('logout').'"', false)
            ->assertDontSee('Explore Opportunities')
            ->assertDontSee('Find Scholarships')
            ->assertSee('Missing')
            ->assertSee('key=[redacted]')
            ->assertDontSee('secret-value', false)
            ->assertDontSee('secret-bearer', false);
    }

    public function test_admin_can_create_edit_verify_publish_and_delete_manual_scholarships(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $existing = $this->createScholarship(['title' => 'Preserved Existing Scholarship']);
        $attributes = [
            'title' => 'New Manual Scholarship',
            'organization' => 'Example University',
            'country' => 'Germany',
            'description' => 'Official description.',
            'degree_levels_present' => '1',
            'degree_levels' => ['masters', 'phd'],
            'eligible_nationalities_text' => "Pakistani\nInternational students",
            'academic_fields_text' => "Computer Science\nEngineering",
            'eligibility_requirements_text' => "Eligible applicants must be enrolled.\nMinimum GPA of 3.0.",
            'funding_type' => 'fully funded',
            'benefits_text' => "Tuition\nMonthly stipend",
            'application_opening_date' => today()->addDay()->toDateString(),
            'application_deadline' => today()->addDays(30)->toDateString(),
            'source_url' => 'https://university.edu/scholarships/new-manual',
            'official_application_url' => 'https://apply.university.edu/new-manual',
            'verification_status' => 'unverified',
            'status' => 'pending_verification',
        ];

        $this->actingAs($admin)
            ->get(route('admin.scholarships.index'))
            ->assertOk()
            ->assertSee($existing->title)
            ->assertSee('Manage Scholarships')
            ->assertSee('Official source')
            ->assertSee('onsubmit="return confirm(', false);

        $this->actingAs($admin)
            ->get(route('admin.scholarships.create'))
            ->assertOk()
            ->assertSee('Official source URL')
            ->assertSee('Pending official source review');

        $this->actingAs($admin)
            ->post(route('admin.scholarships.store'), $attributes)
            ->assertRedirect(route('admin.scholarships.index'))
            ->assertSessionHas('status');

        $manual = Scholarship::query()->where('title', $attributes['title'])->firstOrFail();
        $this->assertSame('manual_admin', $manual->external_id_source);
        $this->assertSame('unverified', $manual->verification_status);
        $this->assertSame('pending_verification', $manual->status);
        $this->assertSame(['masters', 'phd'], $manual->degree_levels);
        $this->assertSame(['Computer Science', 'Engineering'], $manual->academic_fields);

        $this->actingAs($admin)
            ->get(route('admin.scholarships.edit', $manual))
            ->assertOk()
            ->assertSee('New Manual Scholarship')
            ->assertSee('Pending official source review');

        $update = array_merge($attributes, [
            'verification_status' => 'verified',
            'status' => 'upcoming',
            'source_reviewed' => '1',
            'title' => 'Updated Manual Scholarship',
        ]);
        $this->actingAs($admin)
            ->put(route('admin.scholarships.update', $manual), $update)
            ->assertRedirect(route('admin.scholarships.index'));

        $this->assertDatabaseHas('scholarships', [
            'id' => $manual->id,
            'title' => 'Updated Manual Scholarship',
            'verification_status' => 'verified',
            'status' => 'upcoming',
            'external_id_source' => 'manual_admin',
        ]);
        $this->assertNotNull($manual->fresh()->last_verified_at);

        $this->actingAs($admin)
            ->delete(route('admin.scholarships.destroy', $manual))
            ->assertRedirect(route('admin.scholarships.index'));

        $this->assertDatabaseMissing('scholarships', ['id' => $manual->id]);
        $this->assertDatabaseHas('scholarships', ['id' => $existing->id]);
    }

    public function test_admin_cannot_publish_or_verify_without_confirming_source_review(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $attributes = [
            'title' => 'Unreviewed Manual Scholarship',
            'source_url' => 'https://university.edu/scholarships/unreviewed',
            'degree_levels_present' => '1',
            'verification_status' => 'verified',
            'status' => 'active',
        ];

        $this->actingAs($admin)
            ->post(route('admin.scholarships.store'), $attributes)
            ->assertSessionHasErrors('source_reviewed');

        $this->assertDatabaseMissing('scholarships', ['title' => $attributes['title']]);

        $attributes['source_reviewed'] = '1';
        $attributes['source_url'] = 'http://university.edu/not-https';
        $this->actingAs($admin)
            ->post(route('admin.scholarships.store'), $attributes)
            ->assertSessionHasErrors('source_url');
    }

    public function test_missing_api_configuration_is_recorded_without_dispatching_a_job(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        config([
            'services.tavily.key' => null,
            'services.gemini.key' => null,
        ]);
        Queue::fake();

        $this->actingAs($admin)
            ->post(route('admin.discovery.trigger'))
            ->assertRedirect()
            ->assertSessionHas('error');

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('scholarship_discovery_runs', [
            'trigger' => 'manual',
            'status' => 'failed',
            'requested_by' => $admin->id,
        ]);
    }

    public function test_manual_discovery_queues_existing_job_and_records_requester(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        config([
            'services.tavily.key' => 'test-tavily-key',
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-model',
        ]);
        Queue::fake();

        $this->actingAs($admin)
            ->post(route('admin.discovery.trigger'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Discovery run queued for processing.');

        $run = ScholarshipDiscoveryRun::query()->firstOrFail();
        $this->assertSame('queued', $run->status);
        $this->assertSame($admin->id, $run->requested_by);
        Queue::assertPushed(
            DiscoverScholarshipsJob::class,
            fn (DiscoverScholarshipsJob $job): bool => $job->runId === $run->id
                && $job->trigger === 'manual'
                && $job->requestedBy === $admin->id,
        );
    }

    public function test_discovery_job_updates_the_run_with_actual_report_counts(): void
    {
        $admin = User::factory()->create();
        $run = app(ScholarshipDiscoveryRunRecorder::class)->queue('manual', $admin->id);
        $report = [
            'queries' => 4,
            'results' => 7,
            'created' => 2,
            'updated' => 1,
            'skipped' => 3,
            'source_errors' => 1,
            'expired' => 2,
        ];

        $this->mock(ScholarshipDiscoveryService::class, function (MockInterface $mock) use ($report): void {
            $mock->shouldReceive('discover')->once()->andReturn($report);
        });

        DiscoverScholarshipsJob::dispatchSync($run->id, 'manual', $admin->id);

        $run->refresh();
        $this->assertSame('succeeded', $run->status);
        $this->assertSame(7, $run->results);
        $this->assertSame(2, $run->created_count);
        $this->assertSame(1, $run->updated_count);
        $this->assertSame(3, $run->skipped_count);
        $this->assertSame(1, $run->source_errors);
        $this->assertSame(2, $run->expired_count);
        $this->assertNotNull($run->completed_at);
    }

    private function createScholarship(array $attributes = []): Scholarship
    {
        $this->sourceCounter++;

        return Scholarship::create(array_merge([
            'title' => 'Admin Test Scholarship '.$this->sourceCounter,
            'country' => 'Germany',
            'degree_levels' => ['undergraduate'],
            'eligible_nationalities' => ['Pakistani students'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['Minimum GPA of 2.0'],
            'official_application_url' => 'https://apply.example.edu/award',
            'source_url' => 'https://example.edu/admin-award-'.$this->sourceCounter,
            'verification_status' => 'verified',
            'status' => 'active',
            'application_deadline' => today()->addDays(20)->toDateString(),
        ], $attributes));
    }
}
