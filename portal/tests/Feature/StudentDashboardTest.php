<?php

namespace Tests\Feature;

use App\Models\Scholarship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $sourceCounter = 0;

    public function test_dashboard_and_saved_scholarships_require_authentication(): void
    {
        $scholarship = $this->createScholarship();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('dashboard.preferences'))->assertRedirect(route('login'));
        $this->get(route('opportunities.available'))->assertRedirect(route('login'));
        $this->get(route('saved'))->assertRedirect(route('login'));
        $this->post(route('scholarships.save', $scholarship))
            ->assertRedirect(route('register'))
            ->assertSessionHas(
                'url.intended',
                route('scholarships.show', $scholarship, false),
            );
    }

    public function test_dashboard_uses_student_navigation_and_a_csrf_protected_profile_menu(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk();

        $response
            ->assertSee('Dashboard')
            ->assertSee('Find Scholarships')
            ->assertSee('Available Opportunities')
            ->assertSee('Saved Scholarships')
            ->assertSee('Academic Preferences')
            ->assertSee('href="'.route('dashboard.preferences').'"', false)
            ->assertSee('class="dropdown-item" href="'.route('dashboard.preferences').'"', false)
            ->assertDontSee('class="nav-link" href="'.route('dashboard.preferences').'"', false)
            ->assertDontSee('Update Academic Preferences')
            ->assertDontSee('Complete your preferences')
            ->assertDontSee('Preferred degree levels')
            ->assertDontSee('Preferred Study Country')
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('name="_token"', false)
            ->assertDontSee('Explore Opportunities')
            ->assertDontSee('Contact')
            ->assertDontSee('Sign Up')
            ->assertDontSee('Recently discovered')
            ->assertDontSee('sh-dashboard-nav');
    }

    public function test_profile_preferences_are_persisted_and_used_for_recommendations(): void
    {
        $student = User::factory()->create([
            'country_preferences' => ['Canada', 'France'],
        ]);
        $matching = $this->createScholarship([
            'title' => 'Eligible Computer Science Scholarship',
            'country' => 'Germany',
            'eligible_nationalities' => ['Pakistani students'],
            'degree_levels' => ['undergraduate'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => [
                'Currently enrolled in an undergraduate degree program.',
                'Minimum CGPA of 2.5 out of 4.0',
            ],
        ]);
        $this->createScholarship([
            'title' => 'Nationality Mismatch Scholarship',
            'eligible_nationalities' => ['Indian students'],
        ]);
        $this->createScholarship([
            'title' => 'Degree Mismatch Scholarship',
            'degree_levels' => ['phd'],
        ]);
        $this->createScholarship([
            'title' => 'CGPA Mismatch Scholarship',
            'eligibility_requirements' => ['Minimum CGPA of 3.5 out of 4.0'],
        ]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('dashboard.preferences'))
            ->assertDontSee('Preferred degree levels')
            ->assertDontSee('Preferred Study Country')
            ->assertDontSee('Update Academic Preferences');

        $this->actingAs($student)
            ->get(route('dashboard.preferences'))
            ->assertOk()
            ->assertSee('Academic preferences')
            ->assertSee('Preferred degree levels')
            ->assertSee('Preferred Study Country')
            ->assertSee('Edit Preferences')
            ->assertSee('Save/Update Preferences')
            ->assertSee('id="academic-preference-fields" class="border-0 p-0 m-0" disabled', false)
            ->assertSee('value="Germany"', false)
            ->assertSee('Germany')
            ->assertDontSee('multiple', false)
            ->assertSee('Other saved countries: France');

        $this->actingAs($student)
            ->put(route('dashboard.profile.update'), [
                'name' => 'Updated Student',
                'nationality' => 'Pakistani',
                'degree_level' => 'undergraduate',
                'education_level' => 'undergraduate',
                'specific_degree' => 'BSc Computer Science',
                'academic_field' => 'Computer Science',
                'preferred_study_country' => 'Germany',
                'preferred_degree_levels' => ['undergraduate', 'masters'],
                'preferred_funding_types' => ['fully_funded'],
                'language_test' => 'ielts',
                'language_test_status' => 'taken',
                'cgpa' => '3.00',
            ])
            ->assertRedirect(route('dashboard.preferences'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'name' => 'Updated Student',
            'nationality' => 'Pakistani',
            'education_level' => 'undergraduate',
            'specific_degree' => 'BSc Computer Science',
            'academic_field' => 'Computer Science',
            'cgpa' => 3,
        ]);
        $this->assertSame(['Germany', 'Canada', 'France'], $student->fresh()->country_preferences);
        $this->assertSame(['undergraduate', 'masters'], $student->fresh()->preferred_degree_levels);
        $this->assertSame(['fully_funded'], $student->fresh()->preferred_funding_types);
        $this->assertSame('ielts', $student->fresh()->language_test);
        $this->assertSame('taken', $student->fresh()->language_test_status);

        $this->actingAs($student)
        ->get(route('dashboard.preferences'))
        ->assertOk()
        ->assertSee('Pakistani')
        ->assertSee('disabled', false)
        ->assertSee('Edit Preferences')
        ->assertSee('id="save-academic-preferences"', false)
        ->assertSee('class="btn btn-primary d-none"', false);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('100%')
            ->assertViewHas('recommendations', fn ($recommendations): bool =>
                $recommendations->pluck('id')->all() === [$matching->getKey()]
                    && $recommendations->count() === 1
                    && str_contains(
                        $recommendations->first()->recommendation_reason,
                        'current education level',
                    )
            )
            ->assertViewHas('upcomingDeadlines', fn ($deadlines): bool =>
                $deadlines->contains('id', $matching->getKey())
            );
    }

    public function test_recommendations_return_three_ranked_matches_with_evidence_based_reasons(): void
    {
        $student = User::factory()->create([
            'nationality' => 'Pakistani',
            'preferred_degree_levels' => ['masters'],
            'academic_field' => 'Computer Science',
            'country_preferences' => ['Germany'],
            'preferred_funding_types' => ['fully_funded'],
            'cgpa' => '3.20',
        ]);
        $best = $this->createScholarship([
            'title' => 'Best Profile Match',
            'degree_levels' => ['masters'],
            'eligibility_requirements' => ['Minimum CGPA of 3.0 out of 4.0'],
        ]);
        $second = $this->createScholarship([
            'title' => 'Second Profile Match',
            'degree_levels' => ['masters'],
            'country' => 'Germany',
            'funding_type' => 'partially funded',
            'eligibility_requirements' => ['Minimum CGPA of 3.0 out of 4.0'],
        ]);
        $third = $this->createScholarship([
            'title' => 'Third Profile Match',
            'degree_levels' => ['masters'],
            'country' => 'France',
            'funding_type' => 'partial grant',
            'eligibility_requirements' => ['Minimum CGPA of 2.5 out of 4.0'],
        ]);
        $belowTopThree = $this->createScholarship([
            'title' => 'Lower Profile Match',
            'degree_levels' => [],
            'academic_fields' => [],
            'country' => null,
            'funding_type' => null,
            'eligible_nationalities' => ['Pakistani students'],
            'eligibility_requirements' => [],
        ]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('recommendations', function ($recommendations) use (
                $best,
                $second,
                $third,
                $belowTopThree,
            ): bool {
                return $recommendations->count() === 3
                    && $recommendations->pluck('id')->all() === [
                        $best->getKey(),
                        $second->getKey(),
                        $third->getKey(),
                    ]
                    && $recommendations->every(
                        fn (Scholarship $scholarship): bool => filled($scholarship->recommendation_reason),
                    )
                    && ! $recommendations->contains('id', $belowTopThree->getKey());
            })
            ->assertSee('Why this matches:')
            ->assertSee('Your nationality is listed as eligible.');
    }

    public function test_recommendations_exclude_explicit_field_and_unmet_language_test_mismatches(): void
    {
        $student = User::factory()->create([
            'nationality' => 'Pakistani',
            'preferred_degree_levels' => ['masters'],
            'academic_field' => 'Computer Science',
            'language_test' => 'ielts',
            'language_test_status' => 'not_taken',
        ]);
        $this->createScholarship([
            'title' => 'Required IELTS Scholarship',
            'degree_levels' => ['masters'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['IELTS required'],
        ]);
        $this->createScholarship([
            'title' => 'Engineering Only Scholarship',
            'degree_levels' => ['masters'],
            'academic_fields' => ['Engineering'],
        ]);
        $available = $this->createScholarship([
            'title' => 'No Language Test Mismatch',
            'degree_levels' => ['masters'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['Minimum GPA of 2.5'],
        ]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('recommendations', fn ($recommendations): bool =>
                $recommendations->pluck('id')->all() === [$available->getKey()]
            )
            ->assertSee('No Language Test Mismatch');
    }

    public function test_specific_degree_can_match_a_supported_academic_field(): void
    {
        $student = User::factory()->create([
            'specific_degree' => 'BSc Computer Science',
        ]);
        $matching = $this->createScholarship([
            'title' => 'Computer Science Degree Match',
            'academic_fields' => ['Computer Science'],
        ]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('recommendations', fn ($recommendations): bool =>
                $recommendations->pluck('id')->all() === [$matching->getKey()]
                    && str_contains(
                        $recommendations->first()->recommendation_reason,
                        'specific degree aligns',
                    )
            );
    }

    public function test_empty_recommendations_show_a_personalized_empty_state(): void
    {
        $student = User::factory()->create([
            'nationality' => 'Pakistani',
            'preferred_degree_levels' => ['undergraduate'],
        ]);
        $recent = $this->createScholarship([
            'title' => 'Recent but Ineligible for Profile',
            'eligible_nationalities' => ['Indian students'],
            'degree_levels' => ['masters'],
        ]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('recommendations', fn ($recommendations): bool => $recommendations->isEmpty())
            ->assertSee('No published opportunities currently match your saved profile.')
            ->assertDontSee('Recently discovered');
    }

    public function test_dashboard_limits_recommendation_deadline_and_saved_previews(): void
    {
        $student = User::factory()->create([
            'nationality' => 'Pakistani',
            'preferred_degree_levels' => ['undergraduate'],
        ]);
        $scholarships = [];

        for ($index = 1; $index <= 5; $index++) {
            $scholarships[] = $this->createScholarship([
                'title' => 'Dashboard Preview Scholarship '.$index,
            ]);
        }

        foreach ($scholarships as $scholarship) {
            $this->actingAs($student)
                ->post(route('scholarships.save', $scholarship))
                ->assertSessionHas('status');
        }

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('recommendations', fn ($recommendations): bool =>
                $recommendations->count() <= 3
            )
            ->assertViewHas('upcomingDeadlines', fn ($deadlines): bool =>
                $deadlines->count() === 3
            )
            ->assertViewHas('upcomingDeadlineCount', 5)
            ->assertViewHas('savedScholarships', fn ($saved): bool =>
                $saved->count() === 3
            )
            ->assertViewHas('savedScholarshipCount', 5)
            ->assertViewHas('savedScholarshipIds', fn ($ids): bool =>
                count($ids) === 5
            );
    }

    public function test_saved_scholarships_are_scoped_to_the_current_student(): void
    {
        $student = User::factory()->create();
        $anotherStudent = User::factory()->create();
        $scholarship = $this->createScholarship();

        $this->actingAs($student)
            ->post(route('scholarships.save', $scholarship))
            ->assertSessionHas('status');
        $this->actingAs($anotherStudent)
            ->post(route('scholarships.save', $scholarship))
            ->assertSessionHas('status');

        $this->actingAs($anotherStudent)
            ->delete(route('scholarships.unsave', $scholarship))
            ->assertSessionHas('status');

        $this->assertTrue(
            $student->fresh()->scholarships()->whereKey($scholarship->getKey())->exists(),
        );
        $this->assertFalse(
            $anotherStudent->fresh()->scholarships()->whereKey($scholarship->getKey())->exists(),
        );

        $this->actingAs($student)
            ->get(route('saved'))
            ->assertOk()
            ->assertSee($scholarship->title);
    }

    public function test_profile_validation_and_unverified_saves_are_rejected(): void
    {
        $student = User::factory()->create();
        $unverified = $this->createScholarship([
            'verification_status' => 'unverified',
        ]);

        $this->actingAs($student)
            ->put(route('dashboard.profile.update'), [
                'name' => '',
                'cgpa' => 5,
            ])
            ->assertSessionHasErrors(['name', 'cgpa']);

        $this->actingAs($student)
            ->put(route('dashboard.profile.update'), [
                'name' => 'Valid Name',
                'preferred_degree_levels' => ['unknown_level'],
                'preferred_funding_types' => ['unknown_funding'],
                'language_test' => 'ielts',
            ])
            ->assertSessionHasErrors([
                'preferred_degree_levels.0',
                'preferred_funding_types.0',
                'language_test_status',
            ]);

        $this->actingAs($student)
            ->post(route('scholarships.save', $unverified))
            ->assertNotFound();

        $this->assertFalse(
            $student->fresh()->scholarships()->whereKey($unverified->getKey())->exists(),
        );
    }

    public function test_saved_page_hides_records_that_no_longer_meet_public_availability_rules(): void
    {
        $student = User::factory()->create();
        $expired = $this->createScholarship([
            'title' => 'Unavailable Saved Award',
            'status' => 'expired',
            'application_deadline' => today()->subDay()->toDateString(),
        ]);
        $student->scholarships()->attach($expired->getKey());

        $this->actingAs($student)
            ->get(route('saved'))
            ->assertOk()
            ->assertDontSee('Unavailable Saved Award')
            ->assertSee('Your saved list is empty');
    }

    private function createScholarship(array $attributes = []): Scholarship
    {
        $this->sourceCounter++;

        return Scholarship::create(array_merge([
            'title' => 'Dashboard Test Scholarship '.$this->sourceCounter,
            'organization' => 'Example University',
            'country' => 'Germany',
            'description' => 'A verified research scholarship.',
            'degree_levels' => ['undergraduate'],
            'eligible_nationalities' => ['Pakistani students'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['Minimum GPA of 2.0'],
            'funding_type' => 'fully funded',
            'benefits' => ['tuition'],
            'application_deadline' => today()->addDays(20)->toDateString(),
            'official_application_url' => 'https://apply.example.edu/award',
            'source_url' => 'https://example.edu/dashboard-award-'.$this->sourceCounter,
            'verification_status' => 'verified',
            'last_verified_at' => now(),
            'status' => 'active',
        ], $attributes));
    }
}
