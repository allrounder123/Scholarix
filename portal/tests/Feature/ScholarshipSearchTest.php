<?php

namespace Tests\Feature;

use App\Models\Scholarship;
use App\Models\User;
use App\Services\Scholarships\ScholarshipSearchQueryParser;
use App\Services\Scholarships\ScholarshipRecommendationService;
use App\Services\Scholarships\ScholarshipSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScholarshipSearchTest extends TestCase
{
    use RefreshDatabase;

    private int $sourceCounter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tavily.key' => null,
            'services.gemini.key' => null,
        ]);
        Http::preventStrayRequests();
    }

    public function test_natural_language_search_applies_country_nationality_degree_and_funding_criteria(): void
    {
        $this->createScholarship([
            'title' => 'Germany Undergraduate Research Award',
            'country' => 'Germany',
            'eligible_nationalities' => ['Pakistani students'],
            'degree_levels' => ['undergraduate'],
            'funding_type' => 'fully funded',
        ]);
        $this->createScholarship([
            'title' => 'United States Masters Award',
            'country' => 'United States',
            'eligible_nationalities' => ['Indian students'],
            'degree_levels' => ['masters'],
            'funding_type' => 'partially funded',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
            'q' => 'Fully funded scholarships for Pakistani undergraduate students in Germany',
        ]))
            ->assertOk()
            ->assertSee('Germany Undergraduate Research Award')
            ->assertDontSee('United States Masters Award');
    }

    public function test_natural_language_uk_country_is_reflected_in_the_country_filter(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'Masters scholarships in UK']))
            ->assertOk()
            ->assertSee('option value="United Kingdom" selected', false);
    }

    public function test_explicit_country_filter_overrides_natural_language_country_intent(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
                'q' => 'Masters scholarships in UK',
                'country' => 'Germany',
            ]))
            ->assertOk()
            ->assertSee('option value="Germany" selected', false)
            ->assertDontSee('option value="United Kingdom" selected', false);
    }

    public function test_combined_count_and_pagination_use_deduplicated_database_and_live_totals(): void
    {
        $this->createScholarship([
            'title' => 'Database UK Masters Award One',
            'country' => 'United Kingdom',
            'degree_levels' => ['masters'],
        ]);
        $this->createScholarship([
            'title' => 'Database UK Masters Award Two',
            'country' => 'United Kingdom',
            'degree_levels' => ['masters'],
        ]);

        $liveResults = collect();

        for ($index = 1; $index <= 16; $index++) {
            $liveResults->push(new Scholarship([
                'title' => 'Live UK Masters Award '.$index,
                'country' => 'United Kingdom',
                'degree_levels' => ['masters'],
                'verification_status' => 'unverified',
                'source_url' => 'https://external.example/live-'.$index,
            ]));
        }

        $filters = ['q' => 'Masters scholarships in UK'];
        $criteria = app(ScholarshipSearchQueryParser::class)->parse($filters['q']);
        $results = app(ScholarshipSearchService::class)->search(
            $filters,
            $criteria,
            $liveResults,
        );

        $this->assertSame(18, $results->total());
        $this->assertSame(2, $results->lastPage());
        $this->assertSame(2, $results->getOptions()['database_count']);
        $this->assertSame(16, $results->getOptions()['live_count']);
        $this->assertCount(12, $results->items());
    }

    public function test_masters_query_does_not_expand_to_all_postgraduate_degree_levels(): void
    {
        $parser = app(ScholarshipSearchQueryParser::class);
        $masters = $parser->parse('Masters scholarships');
        $postgraduate = $parser->parse('postgraduate scholarships');

        $this->assertSame(['masters'], $masters['degree_levels']);
        $this->assertNotContains('postgraduate', $masters['degree_terms']);
        $this->assertSame(['postgraduate'], $postgraduate['degree_levels']);
        $this->assertContains('masters', $postgraduate['degree_terms']);
    }

    public function test_phase_five_queries_and_individual_or_combined_filters_match_records(): void
    {
        $this->createScholarship([
            'title' => 'UK Fully Funded Pakistani Masters Award',
            'country' => 'United Kingdom',
            'eligible_nationalities' => ['Pakistani students'],
            'degree_levels' => ['masters'],
            'funding_type' => 'fully funded',
        ]);
        $this->createScholarship([
            'title' => 'UK Partially Funded Pakistani Masters Award',
            'country' => 'United Kingdom',
            'eligible_nationalities' => ['Pakistani students'],
            'degree_levels' => ['masters'],
            'funding_type' => 'partially funded',
        ]);
        $this->createScholarship([
            'title' => 'Germany Fully Funded Pakistani Masters Award',
            'country' => 'Germany',
            'eligible_nationalities' => ['Pakistani students'],
            'degree_levels' => ['masters'],
            'funding_type' => 'fully funded',
        ]);
        $this->createScholarship([
            'title' => 'UK Fully Funded Pakistani PhD Award',
            'country' => 'United Kingdom',
            'eligible_nationalities' => ['Pakistani students'],
            'degree_levels' => ['postgraduate', 'phd'],
            'funding_type' => 'fully funded',
        ]);
        $this->createScholarship([
            'title' => 'UK Fully Funded Indian Masters Award',
            'country' => 'United Kingdom',
            'eligible_nationalities' => ['Indian students'],
            'degree_levels' => ['masters'],
            'funding_type' => 'fully funded',
        ]);
        $this->createScholarship([
            'title' => 'UK Fully Funded International Masters Award',
            'country' => 'United Kingdom',
            'eligible_nationalities' => ['International students'],
            'degree_levels' => ['masters'],
            'funding_type' => 'fully funded',
        ]);

        $this->actingAs(User::factory()->create());

        $queryCases = [
            ['q' => 'Fully funded Masters scholarships in UK for Pakistani students', 'count' => 2],
            ['q' => 'scholarships for international students', 'count' => 1],
            ['q' => 'Masters scholarships in UK', 'count' => 4],
            ['q' => 'scholarships for Pakistani students', 'count' => 5],
            ['q' => 'fully funded scholarships', 'count' => 5],
            ['q' => 'scholarships in Atlantis for Uzbek students', 'count' => 0],
        ];

        foreach ($queryCases as $case) {
            $this->get(route('scholarships', ['q' => $case['q']]))
                ->assertOk()
                ->assertViewHas(
                    'scholarships',
                    fn ($results): bool => $results->total() === $case['count'],
                );
        }

        $filterCases = [
            [['country' => 'United Kingdom'], 5],
            [['degree_level' => 'masters'], 5],
            [['funding_type' => 'fully_funded'], 5],
            [['nationality' => 'Pakistani'], 5],
            [[
                'country' => 'United Kingdom',
                'degree_level' => 'masters',
                'funding_type' => 'fully_funded',
                'nationality' => 'Pakistani',
            ], 2],
        ];

        foreach ($filterCases as [$filters, $expectedCount]) {
            $this->get(route('scholarships', $filters))
                ->assertOk()
                ->assertViewHas(
                    'scholarships',
                    fn ($results): bool => $results->total() === $expectedCount,
                );
        }

        Http::assertNothingSent();
    }

    public function test_ielts_and_gpa_criteria_filter_eligibility_requirements(): void
    {
        $this->createScholarship([
            'title' => 'Accessible Masters Award',
            'degree_levels' => ['masters'],
            'eligibility_requirements' => ['IELTS not required', 'Minimum CGPA of 2.5 out of 4.0'],
        ]);
        $this->createScholarship([
            'title' => 'Higher GPA Masters Award',
            'degree_levels' => ['masters'],
            'eligibility_requirements' => ['IELTS not required', 'Minimum GPA of 3.5 out of 4.0'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
                'q' => "Master's scholarships without IELTS for students with a 3.0 CGPA",
            ]))
            ->assertOk()
            ->assertSee('Accessible Masters Award')
            ->assertDontSee('Higher GPA Masters Award');

        $criteria = app(ScholarshipSearchQueryParser::class)->parse(
            'PhD scholarships in Artificial Intelligence for Pakistani students',
        );
        $this->assertSame(['phd'], $criteria['degree_levels']);
        $this->assertContains('Artificial Intelligence', $criteria['academic_fields']);
        $this->assertContains('Pakistani', $criteria['nationality_terms']);
    }

    public function test_deadline_filter_and_sort_use_database_records(): void
    {
        $this->createScholarship([
            'title' => 'Later Deadline Award',
            'application_deadline' => today()->addDays(20)->toDateString(),
        ]);
        $this->createScholarship([
            'title' => 'Sooner Deadline Award',
            'application_deadline' => today()->addDays(5)->toDateString(),
        ]);
        $this->createScholarship([
            'title' => 'Outside Deadline Window Award',
            'application_deadline' => today()->addDays(60)->toDateString(),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
                'deadline' => '30_days',
                'sort' => 'deadline_soonest',
            ]))
            ->assertOk()
            ->assertSeeInOrder(['Sooner Deadline Award', 'Later Deadline Award'])
            ->assertDontSee('Outside Deadline Window Award');
    }

    public function test_relevance_sort_prefers_title_matches_to_description_only_matches(): void
    {
        $this->createScholarship([
            'title' => 'Machine Learning Graduate Scholarship',
            'academic_fields' => ['Computer Science'],
        ]);
        $this->createScholarship([
            'title' => 'General Research Award',
            'description' => 'Research in machine learning.',
            'academic_fields' => ['Computer Science'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
                'q' => 'Computer Science machine learning scholarships in Germany',
            ]))
            ->assertOk()
            ->assertSeeInOrder([
                'Machine Learning Graduate Scholarship',
                'General Research Award',
            ]);
    }

    public function test_natural_language_keywords_are_alternatives_and_international_is_contextual(): void
    {
        $this->createScholarship(['title' => 'Robotics Research Award']);
        $this->createScholarship(['title' => 'Quantum Physics Award']);
        $parser = app(ScholarshipSearchQueryParser::class);
        $international = $parser->parse('international exchange programs');
        $ielts = $parser->parse('scholarships with IELTS not specified');

        $this->assertSame([], $international['nationality_terms']);
        $this->assertSame('not_specified', $ielts['ielts_requirement']);
        $this->assertSame([], $ielts['keywords']);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'robotics quantum']))
            ->assertOk()
            ->assertSee('Robotics Research Award')
            ->assertSee('Quantum Physics Award');
    }

    public function test_pakistani_search_includes_opportunities_open_to_international_students(): void
    {
        $this->createScholarship([
            'title' => 'International Graduate Award',
            'eligible_nationalities' => ['International students'],
        ]);
        $this->createScholarship([
            'title' => 'India-Only Graduate Award',
            'eligible_nationalities' => ['Indian students'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'scholarships for Pakistani students']))
            ->assertOk()
            ->assertSee('International Graduate Award')
            ->assertDontSee('India-Only Graduate Award');
    }

    public function test_international_search_matches_multiple_explicitly_eligible_countries(): void
    {
        $this->createScholarship([
            'title' => 'Pakistan and India Award',
            'eligible_nationalities' => ['Pakistan', 'India'],
        ]);
        $this->createScholarship([
            'title' => 'Single-Country Aliases Award',
            'eligible_nationalities' => ['Pakistan', 'Pakistani'],
        ]);
        $this->createScholarship([
            'title' => 'Pakistan-Only Award',
            'eligible_nationalities' => ['Pakistani students'],
        ]);
        $this->createScholarship([
            'title' => 'International Applicants Award',
            'eligible_nationalities' => ['International applicants'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'scholarships for international students']))
            ->assertOk()
            ->assertSee('Pakistan and India Award')
            ->assertSee('International Applicants Award')
            ->assertDontSee('Single-Country Aliases Award')
            ->assertDontSee('Pakistan-Only Award')
            ->assertViewHas('scholarships', fn ($results): bool => $results->total() === 2);

        $this->get(route('scholarships', ['nationality' => 'International']))
            ->assertOk()
            ->assertSee('Pakistan and India Award')
            ->assertSee('International Applicants Award')
            ->assertDontSee('Pakistan-Only Award')
            ->assertViewHas('scholarships', fn ($results): bool => $results->total() === 2);
    }

    public function test_ielts_requirement_phrase_filters_for_required_ielts(): void
    {
        $this->createScholarship([
            'title' => 'IELTS Required Graduate Award',
            'eligibility_requirements' => ['IELTS required for admission'],
        ]);
        $this->createScholarship([
            'title' => 'IELTS Waiver Graduate Award',
            'eligibility_requirements' => ['IELTS not required'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'scholarships with IELTS requirement']))
            ->assertOk()
            ->assertSee('IELTS Required Graduate Award')
            ->assertDontSee('IELTS Waiver Graduate Award');
    }

    public function test_female_search_matches_women_eligibility_wording(): void
    {
        $this->createScholarship([
            'title' => 'Women in Science Award',
            'eligibility_requirements' => ['Open to women applicants only'],
        ]);
        $this->createScholarship([
            'title' => 'General Science Award',
            'eligibility_requirements' => ['Open to all applicants'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'scholarships for female students']))
            ->assertOk()
            ->assertSee('Women in Science Award')
            ->assertDontSee('General Science Award');
    }

    public function test_public_search_details_and_recommendations_exclude_pending_expired_and_unverified_records(): void
    {
        $available = $this->createScholarship([
            'title' => 'Current Undergraduate Award',
            'application_deadline' => today()->addDays(30)->toDateString(),
        ]);
        $pending = $this->createScholarship([
            'title' => 'Pending Award',
            'status' => 'pending_verification',
        ]);
        $this->createScholarship([
            'title' => 'Expired Award',
            'status' => 'expired',
            'application_deadline' => today()->subDay()->toDateString(),
        ]);
        $this->createScholarship([
            'title' => 'Unverified Award',
            'verification_status' => 'unverified',
        ]);

        $student = User::factory()->create([
            'nationality' => 'Pakistani',
            'degree_level' => 'undergraduate',
        ]);
        $recommendations = app(ScholarshipRecommendationService::class)->recommendFor($student);

        $this->assertSame([$available->getKey()], $recommendations->pluck('id')->all());

        $this->actingAs($student)
            ->get(route('scholarships', ['q' => 'Current Undergraduate Award']))
            ->assertOk()
            ->assertSee('Current Undergraduate Award')
            ->assertDontSee('Pending Award')
            ->assertDontSee('Expired Award')
            ->assertDontSee('Unverified Award');

        $this->get(route('scholarships.show', $pending))->assertNotFound();
    }

    public function test_search_filters_default_to_any_and_render_expanded_options(): void
    {
        $this->createScholarship(['title' => 'Any Filter Scholarship']);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships'))
            ->assertOk()
            ->assertSee('No matching opportunities found')
            ->assertDontSee('Any Filter Scholarship')
            ->assertSee('Any country')
            ->assertSee('Any level')
            ->assertSee('Any funding')
            ->assertSee('Any nationality')
            ->assertSee('Any deadline')
            ->assertSee('Any requirement')
            ->assertSee('postdoctoral')
            ->assertSee('Computer Science')
            ->assertSee('Pakistani (Pakistan)');

        $this->get(route('scholarships', ['deadline' => 'all']))
            ->assertOk()
            ->assertSee('No matching opportunities found')
            ->assertDontSee('Any Filter Scholarship');
    }

    public function test_ielts_required_and_not_stated_filters_match_database_evidence(): void
    {
        $this->createScholarship([
            'title' => 'IELTS Required Award',
            'eligibility_requirements' => ['IELTS required'],
        ]);
        $this->createScholarship([
            'title' => 'IELTS Not Mentioned Award',
            'eligibility_requirements' => ['Minimum CGPA of 3.0'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['ielts' => 'required']))
            ->assertOk()
            ->assertSee('IELTS Required Award')
            ->assertDontSee('IELTS Not Mentioned Award');

        $this->get(route('scholarships', ['ielts' => 'not_specified']))
            ->assertOk()
            ->assertSee('IELTS Not Mentioned Award')
            ->assertDontSee('IELTS Required Award');
    }

    public function test_stipend_only_filter_does_not_match_fully_funded_awards_with_a_stipend(): void
    {
        $this->createScholarship([
            'title' => 'Stipend-Only Award',
            'funding_type' => 'stipend',
        ]);
        $this->createScholarship([
            'title' => 'Fully Funded Award with Stipend',
            'funding_type' => 'fully funded with stipend',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['funding_type' => 'stipend_only']))
            ->assertOk()
            ->assertSee('Stipend-Only Award')
            ->assertDontSee('Fully Funded Award with Stipend');
    }

    public function test_search_results_link_to_record_details_and_official_application(): void
    {
        $scholarship = $this->createScholarship([
            'title' => 'Source-Verified Award',
            'source_url' => 'https://university.edu/source-verified-award',
            'official_application_url' => 'https://apply.university.edu/source-verified-award',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'Source-Verified Award']))
            ->assertOk()
            ->assertSee(route('scholarships.show', $scholarship))
            ->assertSee('https://apply.university.edu/source-verified-award');

        $this->get(route('scholarships.show', $scholarship))
            ->assertOk()
            ->assertSee('Source-Verified Award')
            ->assertSee('https://university.edu/source-verified-award')
            ->assertSee('https://apply.university.edu/source-verified-award')
            ->assertSee('Required documents')
            ->assertSee('Application procedure')
            ->assertSee('Not stated in available source details.');
    }

    public function test_detail_page_displays_available_document_procedure_and_language_evidence(): void
    {
        $scholarship = $this->createScholarship([
            'eligibility_requirements' => [
                'Required documents: academic transcript and proof of enrollment.',
                'Application procedure: submit the online form by the deadline.',
                'IELTS required.',
            ],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships.show', $scholarship))
            ->assertOk()
            ->assertSee('Required documents: academic transcript and proof of enrollment.')
            ->assertSee('Application procedure: submit the online form by the deadline.')
            ->assertSee('IELTS required.');
    }

    public function test_search_and_home_show_useful_empty_states_without_demo_scholarships(): void
    {
        $this->get(route('scholarships'))
            ->assertRedirect(route('register'))
            ->assertSessionHas('url.intended', route('scholarships', [], false));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('No verified opportunities are available yet.')
            ->assertDontSee('Fulbright Scholarship')
            ->assertDontSee('Chevening Scholarship');
    }

    public function test_guests_are_sent_to_registration_for_search_details_and_saving(): void
    {
        $scholarship = $this->createScholarship();

        $this->get(route('scholarships', ['q' => 'Computer Science']))
            ->assertRedirect(route('register'))
            ->assertSessionHas(
                'url.intended',
                route('scholarships', ['q' => 'Computer Science'], false),
            );

        $this->get(route('scholarships.show', $scholarship))
            ->assertRedirect(route('register'))
            ->assertSessionHas(
                'url.intended',
                route('scholarships.show', $scholarship, false),
            );

        $this->post(route('scholarships.save', $scholarship))
            ->assertRedirect(route('register'))
            ->assertSessionHas(
                'url.intended',
                route('scholarships.show', $scholarship, false),
            );

        $this->assertDatabaseMissing('scholarship_user', [
            'scholarship_id' => $scholarship->getKey(),
        ]);
    }

    public function test_search_intent_survives_registration_and_login(): void
    {
        $query = ['q' => 'Computer Science in Germany'];
        $intended = route('scholarships', $query, false);

        $this->get(route('scholarships', $query))
            ->assertRedirect(route('register'));

        $this->post(route('register.store'), [
            'name' => 'Search Student',
            'email' => 'search-student@example.test',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ])->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => 'search-student@example.test',
            'password' => 'secure-password',
        ])->assertRedirect($intended);

        $this->assertAuthenticated();
        $this->get($intended)->assertOk();
    }

    private function createScholarship(array $attributes = []): Scholarship
    {
        $this->sourceCounter++;

        return Scholarship::create(array_merge([
            'title' => 'Test Scholarship '.$this->sourceCounter,
            'organization' => 'Example University',
            'country' => 'Germany',
            'description' => 'A verified research scholarship.',
            'degree_levels' => ['undergraduate'],
            'eligible_nationalities' => ['Pakistani students'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['Minimum GPA of 3.0'],
            'funding_type' => 'fully funded',
            'benefits' => ['tuition'],
            'application_deadline' => today()->addDays(60)->toDateString(),
            'official_application_url' => 'https://apply.example.edu/award',
            'source_url' => 'https://example.edu/scholarship-'.$this->sourceCounter,
            'verification_status' => 'verified',
            'last_verified_at' => now(),
            'status' => 'active',
        ], $attributes));
    }
}
