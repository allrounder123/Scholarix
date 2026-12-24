<?php

namespace Tests\Feature;

use App\Jobs\DiscoverScholarshipsJob;
use App\Models\Scholarship;
use App\Models\User;
use App\Services\Scholarships\ScholarshipDiscoveryException;
use App\Services\Scholarships\ScholarshipDiscoveryRunRecorder;
use App\Services\Scholarships\ScholarshipDiscoveryService;
use App\Services\Scholarships\ScholarshipLiveDiscoveryCoordinator;
use App\Services\Scholarships\ScholarshipSearchQueryParser;
use App\Services\Scholarships\ScholarshipSearchService;
use App\Services\Scholarships\ScholarshipSourcePolicy;
use App\Services\Scholarships\ScholarshipWebSearchService;
use App\Services\Scholarships\TavilyScholarshipSearch;
use App\Services\Scholarships\TavilyScholarshipExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class LiveScholarshipDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tavily.key' => 'test-tavily-key',
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-test-model',
        ]);
        Cache::flush();
        Http::preventStrayRequests();
        Queue::fake();
    }

    public function test_database_results_are_returned_immediately_and_live_job_is_dispatched(): void
    {
        $this->createScholarship('Database Masters Award', 'United Kingdom');

        $response = $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'Masters scholarships']))
            ->assertOk()
            ->assertSee('Database Masters Award')
            ->assertSee('Searching live scholarship sources in the background');

        $response->assertViewHas(
            'scholarships',
            fn ($results): bool => $results->total() === 1,
        );
        $response->assertViewHas(
            'liveDiscovery',
            fn (array $discovery): bool => $discovery['status']['state'] === 'pending',
        );
        $response->assertSee(
            route('scholarships.live-status', $response->viewData('liveDiscovery')['cache_key']),
        );
        $response->assertSee('(() => {', false);
        $response->assertSee('data.state === \'succeeded\'', false);
        $response->assertSee('data.state === \'failed\'', false);
        Queue::assertPushed(DiscoverScholarshipsJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_normalized_duplicate_queries_dispatch_only_one_live_job(): void
    {
        $student = User::factory()->create();

        $this->actingAs($student)
            ->get(route('scholarships', ['q' => 'Fully funded Masters in Australia']))
            ->assertOk();
        $this->actingAs($student)
            ->get(route('scholarships', ['q' => 'fully   funded masters in australia']))
            ->assertOk();

        Queue::assertPushed(DiscoverScholarshipsJob::class, 1);
    }

    public function test_status_endpoint_returns_pending_results_as_html(): void
    {
        $student = User::factory()->create();
        $coordinator = app(ScholarshipLiveDiscoveryCoordinator::class);
        $cacheKey = $coordinator->cacheKey(['q' => 'Masters scholarships']);
        $coordinator->markSucceeded($cacheKey, [[
            'title' => 'Pending Live Award',
            'organization' => 'Example University',
            'country' => 'Australia',
            'degree_levels' => ['masters'],
            'funding_type' => 'fully funded',
            'source_url' => 'https://university.edu/pending-live-award',
            'source_domain' => 'university.edu',
            'source_status' => 'Official domain',
            'snippet' => 'Pending live award search snippet.',
            'extraction_status' => 'search_result',
            'verification_status' => 'pending_verification',
            'status' => 'pending_verification',
        ]]);

        $response = $this->actingAs($student)
            ->get(route('scholarships.live-status', $cacheKey))
            ->assertOk()
            ->assertJson([
                'state' => 'succeeded',
                'completed' => true,
                'count' => 1,
            ]);

        $this->assertStringContainsString('Pending Live Award', $response->json('html'));
        $this->assertStringContainsString('Official domain', $response->json('html'));
        $this->assertStringContainsString('Search result - not verified', $response->json('html'));
    }

    public function test_empty_status_endpoint_stops_polling_with_no_live_result_html(): void
    {
        $coordinator = app(ScholarshipLiveDiscoveryCoordinator::class);
        $cacheKey = $coordinator->cacheKey(['q' => 'qzxvneedle']);
        $coordinator->markSucceeded($cacheKey, []);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships.live-status', $cacheKey))
            ->assertOk()
            ->assertJson([
                'state' => 'succeeded',
                'completed' => true,
                'count' => 0,
                'error' => null,
                'html' => '',
            ]);
    }

    public function test_failed_status_endpoint_returns_clear_error(): void
    {
        $coordinator = app(ScholarshipLiveDiscoveryCoordinator::class);
        $cacheKey = $coordinator->cacheKey(['q' => 'Computer Science']);
        $coordinator->markFailed($cacheKey, new \RuntimeException('provider unavailable'));

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships.live-status', $cacheKey))
            ->assertOk()
            ->assertJson([
                'state' => 'failed',
                'completed' => true,
                'count' => 0,
            ])
            ->assertJsonFragment([
                'error' => 'Live web search failed: provider unavailable',
            ]);
    }

    public function test_targeted_queries_cover_university_government_and_international_sources(): void
    {
        $filters = [
            'q' => 'Fully funded Masters in Australia',
            'country' => 'Australia',
            'degree_level' => 'masters',
            'funding_type' => 'fully_funded',
            'academic_field' => 'Computer Science',
            'nationality' => 'Pakistani',
        ];
        $criteria = app(ScholarshipSearchQueryParser::class)->parse($filters['q']);
        $queries = app(TavilyScholarshipSearch::class)->targetedQueries($filters, $criteria);

        $this->assertCount(4, $queries);
        $this->assertStringContainsString('official university', $queries[0]);
        $this->assertStringContainsString('official government', $queries[1]);
        $this->assertStringContainsString('official international student funding', $queries[2]);
        $this->assertStringContainsString('university research coursework', $queries[3]);

        foreach ($queries as $query) {
            $this->assertStringContainsString('Australia', $query);
            $this->assertStringContainsString('Masters', $query);
            $this->assertStringContainsString('Fully funded', $query);
            $this->assertStringContainsString('Pakistani', $query);
            $this->assertStringContainsString('Computer Science', $query);
        }
    }

    public function test_tavily_basic_search_returns_snippets_and_requests_up_to_twenty_results(): void
    {
        Http::fake([
            'https://api.tavily.com/search' => Http::response([
                'results' => [[
                    'title' => 'Masters Research Award',
                    'url' => 'https://university.edu/masters-award',
                    'score' => 0.9,
                    'content' => 'A Masters research award for eligible international students.',
                ]],
            ]),
        ]);

        $results = app(TavilyScholarshipSearch::class)->search(
            'Masters scholarships in UK',
            [],
            20,
        );

        $this->assertSame(
            'A Masters research award for eligible international students.',
            $results[0]['snippet'],
        );
        Http::assertSent(fn ($request): bool =>
            $request->url() === 'https://api.tavily.com/search'
                && $request->data()['search_depth'] === 'basic'
                && $request->data()['max_results'] === 20
        );
    }

    public function test_live_matching_accepts_missing_nonessential_fields_but_rejects_conflicts(): void
    {
        $service = app(ScholarshipSearchService::class);
        $criteria = app(ScholarshipSearchQueryParser::class)->parse(
            'Fully funded Masters scholarships in Australia',
        );
        $filters = [];
        $missing = new Scholarship([
            'title' => 'Missing Fields Award',
            'funding_type' => null,
        ]);
        $partial = new Scholarship([
            'title' => 'Partial Award',
            'country' => 'Australia',
            'degree_levels' => ['masters'],
            'funding_type' => 'partially funded',
        ]);

        $this->assertTrue($service->matchesCriteria($missing, $filters, $criteria, true));
        $this->assertFalse($service->matchesCriteria($partial, $filters, $criteria, true));
        $this->assertFalse($service->matchesCriteria($missing, $filters, $criteria));
    }

    public function test_relevance_filter_accepts_plural_titles_and_urls_but_rejects_unrelated_pages(): void
    {
        $service = app(ScholarshipWebSearchService::class);
        $method = new \ReflectionMethod($service, 'isLikelyRelevant');

        foreach([
            ['title' => 'Masters scholarships in UK', 'url' => 'https://www.bristol.ac.uk/masters'],
            ['title' => 'Graduate fellowships', 'url' => 'https://university.edu/fellowships'],
            ['title' => 'Research grants', 'url' => 'https://university.edu/grants'],
            ['title' => 'Postgraduate awards', 'url' => 'https://university.edu/awards'],
            ['title' => 'Student bursaries', 'url' => 'https://university.edu/bursaries'],
            ['title' => 'Masters programme', 'url' => 'https://university.edu/scholarships'],
        ] as $result) {
            $this->assertTrue($method->invoke($service, $result), json_encode($result));
        }

        foreach([
            ['title' => 'University course catalogue', 'url' => 'https://university.edu/courses'],
            ['title' => 'Admissions guide', 'url' => 'https://university.edu/admissions'],
            ['title' => 'Scholarships search', 'url' => 'https://university.edu/scholarships/search'],
            ['title' => 'Scholarship finder', 'url' => 'https://university.edu/finder'],
            ['title' => 'Funding directory', 'url' => 'https://university.edu/funding-directory'],
            ['title' => 'Browse scholarships', 'url' => 'https://university.edu/browse'],
            ['title' => 'Masters scholarship video', 'url' => 'https://www.youtube.com/watch?v=abc'],
            ['title' => 'Top 10 scholarships', 'url' => 'https://external.example/top-scholarships'],
            ['title' => 'Scholarship roundup', 'url' => 'https://external.example/scholarship-roundup'],
            ['title' => 'Masters Scholarships in the UK', 'url' => 'https://opportunitiescircle.com/masters-scholarships-in-the-uk', 'snippet' => 'A complete guide to masters scholarships.'],
            ['title' => 'Overview', 'url' => 'https://www.liverpool.ac.uk/study/masters/degree-level/scholarships/overview', 'snippet' => 'Overview'],
            ['title' => 'Degree Level', 'url' => 'https://www.liverpool.ac.uk/study/masters/degree-level', 'snippet' => 'Degree Level'],
            ['title' => 'Liverpool', 'url' => 'https://www.liverpool.ac.uk/study/masters/degree-level', 'snippet' => 'Liverpool degree level information'],
            ['title' => '10 of the most prestigious and fully funded scholarships to study in the UK in 2026', 'url' => 'https://external.example/most-prestigious'],
            ['title' => 'Top Fully Funded Master’s Degree Scholarships UK (2026)', 'url' => 'https://external.example/top-funded'],
            ['title' => 'Which UK universities offer fully funded scholarships?', 'url' => 'https://external.example/which-universities'],
            ['title' => 'Fully Funded Masters in UK: Ultimate Guide for 2026', 'url' => 'https://external.example/ultimate-guide'],
            ['title' => 'University of Liverpool Masters Programs Scholarships 2026', 'url' => 'https://external.example/liverpool-programs'],
        ] as $result) {
            $this->assertFalse($method->invoke($service, $result), json_encode($result));
        }

        $this->assertTrue($method->invoke($service, [
            'title' => 'University of Sussex scholarships',
            'url' => 'https://www.sussex.ac.uk/study/money/scholarships',
            'score' => 0.9,
        ]));

        $this->assertTrue($method->invoke($service, [
            'title' => 'University of Oxford Clarendon Scholarships',
            'url' => 'https://www.ox.ac.uk/clarendon',
            'score' => 0.9,
        ]));
    }

    public function test_live_fallback_cleans_title_and_resolves_country_from_snippet(): void
    {
        $service = app(ScholarshipWebSearchService::class);
        $method = new \ReflectionMethod($service, 'liveAttributes');
        $attributes = $method->invoke($service, [
            'title' => '20) University of Oxford Clarendon Scholarships',
            'url' => 'https://external.example/oxford',
            'score' => 0.9,
            'snippet' => 'The UK government supports Clarendon Scholarships.',
        ], []);

        $this->assertSame(
            'University of Oxford Clarendon Scholarships',
            $attributes['title'],
        );
        $this->assertSame('United Kingdom', $attributes['country']);
    }

    public function test_live_details_are_rejected_when_extracted_title_mismatches_result_title(): void
    {
        $service = app(ScholarshipWebSearchService::class);
        $method = new \ReflectionMethod($service, 'liveAttributes');
        $attributes = $method->invoke($service, [
            'title' => 'University of Oxford Clarendon Scholarships (UK)',
            'url' => 'https://external.example/oxford',
            'score' => 0.9,
            'snippet' => 'Oxford Clarendon Scholarships.',
        ], [
            'title' => 'Chevening Scholarships',
            'description' => 'Chevening content.',
            'country' => 'United Kingdom',
            'degree_levels' => ['masters'],
        ]);

        $this->assertSame(
            'University of Oxford Clarendon Scholarships (UK)',
            $attributes['title'],
        );
        $this->assertSame('search_result', $attributes['extraction_status']);
        $this->assertSame('Oxford Clarendon Scholarships.', $attributes['description']);
    }

    public function test_live_details_are_rejected_for_generic_roundup_titles(): void
    {
        $service = app(ScholarshipWebSearchService::class);
        $method = new \ReflectionMethod($service, 'liveAttributes');

        foreach([
            'Fully Funded Scholarships in UK',
            'Masters Degree UK Guide',
            '30 Fully Funded Masters Scholarships',
        ] as $title) {
            $attributes = $method->invoke($service, [
                'title' => 'A relevant scholarship search result',
                'url' => 'https://external.example/roundup',
                'score' => 0.9,
                'snippet' => 'A relevant scholarship search snippet.',
            ], [
                'title' => $title,
                'description' => 'Roundup content.',
            ]);

            $this->assertSame('search_result', $attributes['extraction_status'], $title);
            $this->assertSame('A relevant scholarship search snippet.', $attributes['description'], $title);
        }
    }

    public function test_pending_live_search_does_not_render_no_matching_message_without_database_results(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'Masters scholarships in UK']))
            ->assertOk()
            ->assertSee('Searching live scholarship sources in the background.')
            ->assertDontSee('No matching opportunities found');
    }

    public function test_official_domain_rules_reject_textual_edu_marker(): void
    {
        $policy = app(ScholarshipSourcePolicy::class);

        $this->assertFalse($policy->isOfficialUrl('https://oxford.edu.eu/fully-funded-masters'));
        $this->assertTrue($policy->isOfficialUrl('https://www.bristol.ac.uk/scholarships'));
        $this->assertTrue($policy->isOfficialUrl('https://university.edu/scholarships'));
    }

    public function test_job_logs_each_pipeline_stage_with_one_correlation_id(): void
    {
        $webSearch = Mockery::mock(ScholarshipWebSearchService::class);
        $coordinator = Mockery::mock(ScholarshipLiveDiscoveryCoordinator::class);
        $report = [
            'tavily_queries_executed' => 4,
            'tavily_results_returned' => 10,
            'relevance_rejected' => 3,
            'official_urls_selected' => 5,
            'extraction_successful' => 4,
            'extraction_failed' => 1,
            'query_matching_passes' => 2,
            'query_matching_failures' => 1,
            'duplicates_skipped' => 1,
            'final_live_results' => 1,
        ];
        $webSearch->shouldReceive('searchWithReport')
            ->once()
            ->andReturn([
                'results' => collect(),
                'report' => $report,
            ]);
        $coordinator->shouldReceive('markRunning')->once()->with('query-hash');
        $coordinator->shouldReceive('markSucceeded')->once()->with('query-hash', []);
        Log::spy();

        $job = new DiscoverScholarshipsJob(
            null,
            'student_search',
            null,
            ['q' => 'Masters scholarships in UK'],
            [],
            'query-hash',
        );
        $job->handle(
            Mockery::mock(ScholarshipDiscoveryService::class),
            Mockery::mock(ScholarshipDiscoveryRunRecorder::class),
            $webSearch,
            $coordinator,
        );

        $this->assertNotNull($job->correlationId);
        Log::shouldHaveReceived('info')
            ->with(
                'Live discovery stage.',
                Mockery::on(fn (array $context): bool =>
                    $context['query_hash'] === 'query-hash'
                    && $context['correlation_id'] === $job->correlationId
                    && isset($context['stage'])
                ),
            )
            ->times(7);
        Log::shouldHaveReceived('info')
            ->with(
                'Live discovery completed.',
                Mockery::on(fn (array $context): bool =>
                    $context['query_hash'] === 'query-hash'
                    && $context['correlation_id'] === $job->correlationId
                    && $context['final_live_results'] === 1
                    && is_int($context['execution_time_ms'])
                ),
            )
            ->once();
    }

    public function test_web_search_report_counts_pipeline_stages(): void
    {
        $tavily = Mockery::mock(TavilyScholarshipSearch::class);
        $sourcePolicy = Mockery::mock(ScholarshipSourcePolicy::class);
        $extractor = Mockery::mock(TavilyScholarshipExtractor::class);
        $search = Mockery::mock(ScholarshipSearchService::class);
        $tavily->shouldReceive('searchTargetedWithReport')
            ->once()
            ->andReturn([
                'results' => [
                    ['title' => 'Scholarships search', 'url' => 'https://university.edu/search', 'score' => 1.0],
                    ['title' => 'Masters Award', 'url' => 'https://university.edu/award', 'score' => 1.0],
                    ['title' => 'Course catalogue', 'url' => 'https://university.edu/courses', 'score' => 0.9],
                ],
                'queries_executed' => 4,
                'tavily_results_returned' => 3,
            ]);
        $sourcePolicy->shouldReceive('isOfficialUrl')->andReturn(true);
        $sourcePolicy->shouldReceive('normalizeUrl')
            ->andReturnUsing(fn (string $url): string => $url);
        $sourcePolicy->shouldReceive('hostFromUrl')->andReturn('university.edu');
        $extractor->shouldReceive('extract')
            ->once()
            ->with(['https://university.edu/award'], Mockery::type('string'))
            ->andReturn([
                'https://university.edu/award' => [
                    'title' => 'Masters Award',
                    'description' => 'Official Masters award.',
                    'degree_levels' => ["Master's"],
                    'country' => 'United Kingdom',
                    'eligible_nationalities' => null,
                    'eligibility_requirements' => null,
                    'funding_amount' => '£20,000',
                    'application_deadline' => '2027-03-15',
                    'official_application_url' => 'https://apply.university.edu/award',
                ],
            ]);
        $search->shouldReceive('matchesCriteria')->once()->andReturn(true);
        $service = new ScholarshipWebSearchService(
            $tavily,
            $sourcePolicy,
            $extractor,
            $search,
        );

        $discovery = $service->searchWithReport(
            ['q' => 'Masters scholarships in UK'],
            app(ScholarshipSearchQueryParser::class)->parse('Masters scholarships in UK'),
        );

        $this->assertSame(1, $discovery['results']->count());
        $this->assertSame(4, $discovery['report']['tavily_queries_executed']);
        $this->assertSame(3, $discovery['report']['tavily_results_returned']);
        $this->assertSame(2, $discovery['report']['relevance_rejected']);
        $this->assertSame(1, $discovery['report']['official_urls_selected']);
        $this->assertSame(1, $discovery['report']['extraction_successful']);
        $this->assertSame(0, $discovery['report']['extraction_failed']);
        $this->assertSame(1, $discovery['report']['query_matching_passes']);
        $this->assertSame(1, $discovery['report']['final_live_results']);
    }

    public function test_extraction_failure_falls_back_to_search_results_and_labels_sources(): void
    {
        $tavily = Mockery::mock(TavilyScholarshipSearch::class);
        $sourcePolicy = Mockery::mock(ScholarshipSourcePolicy::class);
        $extractor = Mockery::mock(TavilyScholarshipExtractor::class);
        $search = Mockery::mock(ScholarshipSearchService::class);
        $officialUrl = 'https://university.edu/award';
        $externalUrl = 'https://external.example/award';
        $tavily->shouldReceive('searchTargetedWithReport')
            ->once()
            ->andReturn([
                'results' => [
                    [
                        'title' => 'Official Masters Award',
                        'url' => $officialUrl,
                        'score' => 1.0,
                        'snippet' => 'Official award search snippet.',
                    ],
                    [
                        'title' => 'External Masters Award',
                        'url' => $externalUrl,
                        'score' => 0.9,
                        'snippet' => 'External award search snippet.',
                    ],
                    [
                        'title' => 'Duplicate Masters Award',
                        'url' => $officialUrl,
                        'score' => 0.8,
                        'snippet' => 'Duplicate snippet.',
                    ],
                ],
                'queries_executed' => 4,
                'tavily_results_returned' => 3,
            ]);
        $sourcePolicy->shouldReceive('normalizeUrl')
            ->andReturnUsing(fn (string $url): string => $url);
        $sourcePolicy->shouldReceive('isOfficialUrl')
            ->andReturnUsing(fn (string $url): bool => str_contains($url, 'university.edu'));
        $sourcePolicy->shouldReceive('hostFromUrl')
            ->andReturnUsing(fn (string $url): string => parse_url($url, PHP_URL_HOST));
        $extractor->shouldReceive('extract')
            ->once()
            ->andThrow(new ScholarshipDiscoveryException('Tavily extraction failed.'));
        $search->shouldReceive('matchesCriteria')->twice()->andReturn(true);
        $service = new ScholarshipWebSearchService(
            $tavily,
            $sourcePolicy,
            $extractor,
            $search,
        );

        $discovery = $service->searchWithReport(
            ['q' => 'Masters scholarships in UK'],
            app(ScholarshipSearchQueryParser::class)->parse('Masters scholarships in UK'),
        );

        $this->assertSame(2, $discovery['results']->count());
        $this->assertSame(1, $discovery['report']['duplicates_skipped']);
        $this->assertSame(0, $discovery['report']['extraction_successful']);
        $this->assertSame(2, $discovery['report']['extraction_failed']);
        $this->assertSame('Official domain', $discovery['results'][0]->source_status);
        $this->assertSame('External source', $discovery['results'][1]->source_status);
        $this->assertSame('search_result', $discovery['results'][0]->extraction_status);
        $this->assertSame('Official award search snippet.', $discovery['results'][0]->snippet);
        $this->assertSame('university.edu', $discovery['results'][0]->source_domain);
        $this->assertSame('unverified', $discovery['results'][0]->verification_status);
        $this->assertDatabaseCount('scholarships', 0);
    }

    public function test_empty_cache_expires_in_five_minutes_and_fresh_search_is_dispatched(): void
    {
        $coordinator = app(ScholarshipLiveDiscoveryCoordinator::class);
        $filters = ['q' => 'Masters scholarships in UK'];
        $cacheKey = $coordinator->cacheKey($filters);
        $coordinator->markSucceeded($cacheKey, []);

        $this->travel(4)->minutes();
        $this->assertSame('succeeded', $coordinator->status($cacheKey)['state']);
        $this->travel(2)->minutes();
        $this->assertSame('not_started', $coordinator->status($cacheKey)['state']);

        $coordinator->start($filters, []);
        Queue::assertPushed(DiscoverScholarshipsJob::class, 1);
    }

    public function test_failed_cache_expires_in_one_minute_and_non_empty_cache_expires_in_six_hours(): void
    {
        $coordinator = app(ScholarshipLiveDiscoveryCoordinator::class);
        $failedKey = $coordinator->cacheKey(['q' => 'Failed query']);
        $coordinator->markFailed($failedKey, new \RuntimeException('provider unavailable'));
        $this->travel(59)->seconds();
        $this->assertSame('failed', $coordinator->status($failedKey)['state']);
        $this->travel(2)->seconds();
        $this->assertSame('not_started', $coordinator->status($failedKey)['state']);

        $nonEmptyKey = $coordinator->cacheKey(['q' => 'Non-empty query']);
        $coordinator->markSucceeded($nonEmptyKey, [['title' => 'Award']]);
        $this->travel(5)->hours();
        $this->travel(59)->minutes();
        $this->assertSame('succeeded', $coordinator->status($nonEmptyKey)['state']);
        $this->travel(2)->minutes();
        $this->assertSame('not_started', $coordinator->status($nonEmptyKey)['state']);
    }

    public function test_concurrent_searches_for_the_same_hash_are_protected_by_the_dispatch_lock(): void
    {
        $coordinator = app(ScholarshipLiveDiscoveryCoordinator::class);
        $filters = ['q' => 'Masters scholarships in UK'];
        $cacheKey = $coordinator->cacheKey($filters);
        $lock = Cache::lock('scholarship-live:'.$cacheKey.':dispatch', 10);
        $this->assertTrue($lock->get());

        $coordinator->start($filters, []);
        Queue::assertNothingPushed();

        $lock->release();
        $coordinator->start($filters, []);
        Queue::assertPushed(DiscoverScholarshipsJob::class, 1);
    }

    public function test_database_matches_remain_visible_when_live_discovery_fails(): void
    {
        $this->createScholarship('Database Masters Award', 'United Kingdom');
        $coordinator = app(ScholarshipLiveDiscoveryCoordinator::class);
        $filters = ['q' => 'Masters scholarships in UK'];
        $cacheKey = $coordinator->cacheKey($filters);
        $coordinator->markFailed($cacheKey, new \RuntimeException('provider unavailable'));

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', $filters))
            ->assertOk()
            ->assertSee('Database Masters Award')
            ->assertSee('Live web search failed: provider unavailable')
            ->assertSee('Matching database results are still shown.');

        Queue::assertNothingPushed();
    }

    private function createScholarship(string $title, string $country = 'Australia'): Scholarship
    {
        return Scholarship::create([
            'title' => $title,
            'country' => $country,
            'degree_levels' => ['masters'],
            'funding_type' => 'fully funded',
            'source_url' => 'https://university.edu/'.strtolower(str_replace(' ', '-', $title)),
            'verification_status' => 'verified',
            'last_verified_at' => now(),
            'status' => 'active',
        ]);
    }
}
