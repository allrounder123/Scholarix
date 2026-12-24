<?php

namespace Tests\Feature;

use App\Models\Scholarship;
use App\Models\ScholarshipDiscoveryRun;
use App\Models\User;
use App\Services\Scholarships\ScholarshipDataValidator;
use App\Services\Scholarships\ScholarshipDiscoveryException;
use App\Services\Scholarships\ScholarshipDiscoveryService;
use App\Services\Scholarships\GeminiScholarshipExtractor;
use App\Services\Scholarships\ScholarshipExtractionException;
use App\Services\Scholarships\ScholarshipRecordRepository;
use App\Services\Scholarships\ScholarshipSourceFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ScholarshipDiscoveryTest extends TestCase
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

        Http::preventStrayRequests();
    }

    public function test_discovery_validates_official_source_evidence_and_updates_duplicates(): void
    {
        $this->fakeSuccessfulDiscovery();

        $service = app(ScholarshipDiscoveryService::class);
        $firstRun = $service->discover(['official scholarship for international students']);
        $secondRun = $service->discover(['official scholarship for international students']);

        $scholarship = Scholarship::query()->firstOrFail();

        $this->assertSame(1, $firstRun['created']);
        $this->assertSame(1, $secondRun['updated']);
        $this->assertSame(1, Scholarship::query()->count());
        $this->assertSame('verified', $scholarship->verification_status);
        $this->assertSame('upcoming', $scholarship->status);
        $this->assertSame('2027-03-15', $scholarship->application_deadline->toDateString());
        $this->assertSame(
            'https://apply.university.edu/award',
            $scholarship->official_application_url,
        );
        $this->assertSame(['Pakistani students'], $scholarship->eligible_nationalities);
    }

    public function test_discovery_respects_robots_disallow_and_does_not_send_blocked_page_to_ai(): void
    {
        Http::fake([
            'https://api.tavily.com/search' => Http::response([
                'results' => [[
                    'title' => 'Private scholarship page',
                    'url' => 'https://university.edu/private/award',
                    'score' => 0.9,
                ]],
            ]),
            'https://university.edu/robots.txt' => Http::response(
                "User-agent: *\nDisallow: /private\n",
                200,
            ),
        ]);

        $report = app(ScholarshipDiscoveryService::class)->discover(['scholarships']);

        $this->assertSame(1, $report['skipped']);
        $this->assertSame(0, Scholarship::query()->count());
        Http::assertNotSent(
            fn (Request $request): bool => str_contains($request->url(), '/private/award')
                || str_contains($request->url(), 'generativelanguage.googleapis.com'),
        );
    }

    public function test_source_fetcher_follows_redirects_only_to_approved_https_official_sources(): void
    {
        config([
            'scholarship_discovery.official_domains' => ['university.edu', 'another-university.edu'],
            'scholarship_discovery.official_domain_suffixes' => [],
        ]);
        Http::fake([
            'https://university.edu/robots.txt' => Http::response('', 404),
            'https://university.edu/old-award' => Http::response('', 301, [
                'Location' => 'https://another-university.edu/current-award?source=official#details',
            ]),
            'https://another-university.edu/robots.txt' => Http::response('', 404),
            'https://another-university.edu/current-award*' => Http::response(
                '<html><body><h1>Current Award</h1><p>Official details.</p></body></html>',
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);

        $source = app(ScholarshipSourceFetcher::class)->fetch('https://university.edu/old-award');

        $this->assertNotNull($source);
        $this->assertSame(
            'https://another-university.edu/current-award?source=official',
            $source['url'],
        );
        $this->assertSame('another-university.edu', $source['host']);
        Http::assertSent(fn (Request $request): bool =>
            parse_url($request->url(), PHP_URL_HOST) === 'another-university.edu'
                && parse_url($request->url(), PHP_URL_PATH) === '/current-award'
        );
    }

    public function test_robots_connection_failure_logs_safe_diagnostic_context(): void
    {
        config([
            'scholarship_discovery.official_domains' => ['university.edu'],
            'scholarship_discovery.official_domain_suffixes' => [],
        ]);
        $attempts = 0;
        Http::fake(function () use (&$attempts): void {
            $attempts++;
            throw new ConnectionException('cURL error 6: Could not resolve host.');
        });
        Log::spy();

        $source = app(ScholarshipSourceFetcher::class)->fetch('https://university.edu/award');

        $this->assertNull($source);
        $this->assertSame(1, $attempts);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Could not read robots.txt; source fetch denied.', [
                'host' => 'university.edu',
                'exception_class' => ConnectionException::class,
                'transport_error' => 'dns_resolution',
            ]);
    }

    public function test_robots_timeout_retries_once_and_succeeds(): void
    {
        config([
            'scholarship_discovery.official_domains' => ['university.edu'],
            'scholarship_discovery.official_domain_suffixes' => [],
        ]);
        $robotsAttempts = 0;
        $pageAttempts = 0;
        Http::fake(function (Request $request) use (&$robotsAttempts, &$pageAttempts) {
            if ($request->url() === 'https://university.edu/robots.txt') {
                $robotsAttempts++;

                if ($robotsAttempts === 1) {
                    throw new ConnectionException('cURL error 28: Operation timed out.');
                }

                return Http::response('', 404);
            }

            $pageAttempts++;

            return Http::response('<html><body><h1>Graduate Award</h1></body></html>', 200, [
                'Content-Type' => 'text/html',
            ]);
        });

        $source = app(ScholarshipSourceFetcher::class)->fetch('https://university.edu/award');

        $this->assertNotNull($source);
        $this->assertSame(2, $robotsAttempts);
        $this->assertSame(1, $pageAttempts);
    }

    public function test_robots_timeout_retries_once_then_remains_denied(): void
    {
        config([
            'scholarship_discovery.official_domains' => ['university.edu'],
            'scholarship_discovery.official_domain_suffixes' => [],
        ]);
        $attempts = 0;
        Http::fake(function () use (&$attempts): void {
            $attempts++;
            throw new ConnectionException('cURL error 28: Operation timed out.');
        });

        $source = app(ScholarshipSourceFetcher::class)->fetch('https://university.edu/award');

        $this->assertNull($source);
        $this->assertSame(2, $attempts);
    }

    public function test_source_fetcher_rejects_unapproved_and_non_https_redirect_destinations(): void
    {
        config([
            'scholarship_discovery.official_domains' => ['university.edu'],
            'scholarship_discovery.official_domain_suffixes' => [],
        ]);
        Http::fake([
            'https://university.edu/robots.txt' => Http::response('', 404),
            'https://university.edu/external-redirect' => Http::response('', 302, [
                'Location' => 'https://outside.example/award',
            ]),
            'https://university.edu/insecure-redirect' => Http::response('', 301, [
                'Location' => 'http://university.edu/insecure-award',
            ]),
        ]);
        $fetcher = app(ScholarshipSourceFetcher::class);

        $this->assertNull($fetcher->fetch('https://university.edu/external-redirect'));
        $this->assertNull($fetcher->fetch('https://university.edu/insecure-redirect'));
        Http::assertNotSent(fn (Request $request): bool =>
            str_contains($request->url(), 'outside.example')
                || str_contains($request->url(), 'insecure-award')
        );
    }

    public function test_missing_provider_credentials_fail_before_any_request(): void
    {
        config([
            'services.tavily.key' => null,
            'services.gemini.key' => null,
        ]);

        try {
            app(ScholarshipDiscoveryService::class)->discover(['scholarships']);
            $this->fail('Discovery should fail when credentials are missing.');
        } catch (ScholarshipDiscoveryException $exception) {
            $this->assertStringContainsString('TAVILY_API_KEY', $exception->getMessage());
            $this->assertStringContainsString('GEMINI_API_KEY', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_discover_page_does_not_search_web_until_a_query_is_submitted(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('scholarships'))
            ->assertOk();

        Http::assertNothingSent();
    }

    public function test_submitted_search_merges_verified_records_with_pending_live_results_without_saving_them(): void
    {
        $this->fakeSuccessfulDiscovery();
        $this->createMatchingScholarship([
            'title' => 'Existing Computer Science Award',
            'source_url' => 'https://another-university.edu/computer-science-award',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
                'q' => 'Computer Science',
                'nationality' => 'Pakistani',
                'funding_type' => 'fully_funded',
            ]))
            ->assertOk()
            ->assertSee('Graduate Research Award')
            ->assertSee('Existing Computer Science Award')
            ->assertSee('Verified in Scholarix')
            ->assertSee('Search result - not verified')
            ->assertSee('https://university.edu/scholarships/award')
            ->assertSee('https://apply.university.edu/award')
            ->assertSee('https://student-blog.example/award')
            ->assertViewHas('scholarships', fn ($results): bool =>
                $results->total() === 3
                    && $results->getCollection()->where('title', 'Graduate Research Award')->count() === 1
                    && $results->getCollection()->where('title', 'Unofficial listing')->count() === 1
            );

        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://api.tavily.com/search'
                && str_contains($request->data()['query'], 'Computer Science')
                && str_contains($request->data()['query'], 'Pakistani')
                && str_contains($request->data()['query'], 'Fully funded')
        );
        Http::assertSent(fn (Request $request): bool =>
            str_contains($request->url(), 'api.tavily.com/extract')
        );
        Http::assertNotSent(fn (Request $request): bool =>
            str_contains($request->url(), 'student-blog.example')
        );
        $this->assertSame(1, Scholarship::query()->count());
    }

    public function test_exact_uk_masters_search_combines_matching_database_and_live_results(): void
    {
        $this->fakeSuccessfulDiscovery();
        $this->createMatchingScholarship([
            'title' => 'Existing UK Pakistani Masters Award',
            'country' => 'United Kingdom',
            'degree_levels' => ['masters'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
                'q' => 'Fully funded Masters scholarships in UK for Pakistani students',
            ]))
            ->assertOk()
            ->assertSee('Graduate Research Award')
            ->assertSee('Existing UK Pakistani Masters Award')
            ->assertSee('Search result - not verified')
            ->assertSee('Verified in Scholarix')
            ->assertSee('verified database')
            ->assertSee('live search results')
            ->assertSee('https://university.edu/scholarships/award')
            ->assertSee('https://apply.university.edu/award')
            ->assertViewHas('scholarships', fn ($results): bool =>
                $results->total() === 3
                    && $results->getCollection()->where('title', 'Graduate Research Award')->count() === 1
                    && $results->getOptions()['database_count'] === 1
                    && $results->getOptions()['live_count'] === 2
            );

        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://api.tavily.com/extract'
                && str_contains(
                    $request->data()['query'] ?? '',
                    'Fully funded Masters scholarships in UK for Pakistani students',
                )
        );
        $this->assertSame(1, Scholarship::query()->count());
    }

    public function test_general_search_falls_back_to_broad_tavily_results_with_the_same_query(): void
    {
        $tavilyCalls = 0;
        $this->fakeSuccessfulDiscovery(function (Request $request) use (&$tavilyCalls) {
            $tavilyCalls++;

            return Http::response([
                'results' => $tavilyCalls === 1
                    ? []
                    : [[
                        'title' => 'Graduate Research Award',
                        'url' => 'https://university.edu/scholarships/award',
                        'score' => 0.9,
                    ]],
            ]);
        });

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'Computer Science scholarships']))
            ->assertOk()
            ->assertSee('Graduate Research Award')
            ->assertSee('Search result - not verified')
            ->assertViewHas('scholarships', fn ($results): bool => $results->total() === 1);

        $this->assertSame(4, $tavilyCalls);
        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://api.tavily.com/search'
                && str_contains($request->data()['query'], 'Computer Science scholarships')
                && ! isset($request->data()['include_domains'])
        );
        $this->assertSame(0, Scholarship::query()->count());
    }

    public function test_live_discovery_is_deduplicated_against_an_existing_database_record(): void
    {
        $this->fakeSuccessfulDiscovery();
        $this->createMatchingScholarship([
            'title' => 'Graduate Research Award',
            'organization' => 'Example University',
            'country' => null,
            'source_url' => 'https://university.edu/scholarships/award',
            'official_application_url' => 'https://apply.university.edu/award',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', [
                'q' => 'Computer Science',
                'nationality' => 'Pakistani',
                'funding_type' => 'fully_funded',
            ]))
            ->assertOk()
            ->assertSee('Verified in Scholarix')
            ->assertSee('Search result - not verified')
            ->assertSee('Open source')
            ->assertSee('Unofficial listing')
            ->assertViewHas('scholarships', fn ($results): bool => $results->total() === 2);

        $this->assertSame(1, Scholarship::query()->count());
    }

    public function test_web_discoveries_must_match_the_submitted_filters(): void
    {
        $this->fakeSuccessfulDiscovery();

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['academic_field' => 'Medicine']))
            ->assertOk()
            ->assertSee('Graduate Research Award')
            ->assertViewHas('scholarships', fn ($results): bool => $results->total() === 2);

        $this->assertSame(0, Scholarship::query()->count());
    }

    public function test_live_search_configuration_errors_are_shown_without_provider_requests(): void
    {
        config([
            'services.tavily.key' => null,
            'services.gemini.key' => null,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('scholarships', ['q' => 'Computer Science scholarships']))
            ->assertOk()
            ->assertSee('Live web search failed:')
            ->assertSee('TAVILY_API_KEY')
            ->assertDontSee('GEMINI_API_KEY');

        Http::assertNothingSent();
    }

    public function test_discovery_command_reports_missing_credentials_without_http_requests(): void
    {
        config([
            'services.tavily.key' => null,
            'services.gemini.key' => null,
        ]);

        $this->artisan('scholarships:discover')
            ->expectsOutput('Scholarship discovery is not configured. Set: TAVILY_API_KEY, GEMINI_API_KEY.')
            ->assertExitCode(1);

        $this->assertDatabaseHas('scholarship_discovery_runs', [
            'trigger' => 'command',
            'status' => 'failed',
        ]);
        Http::assertNothingSent();
    }

    public function test_tavily_rate_limits_are_reported_without_creating_records(): void
    {
        Http::fake([
            'https://api.tavily.com/search' => Http::response([], 429, ['Retry-After' => '30']),
        ]);

        try {
            app(ScholarshipDiscoveryService::class)->discover(['scholarships']);
            $this->fail('A Tavily rate limit should be reported.');
        } catch (ScholarshipDiscoveryException $exception) {
            $this->assertStringContainsString('rate limit', $exception->getMessage());
            $this->assertStringContainsString('30 seconds', $exception->getMessage());
        }

        $this->assertSame(0, Scholarship::query()->count());
    }

    public function test_unverified_title_evidence_is_rejected(): void
    {
        $attributes = app(ScholarshipDataValidator::class)->validatedAttributes(
            [
                'title' => 'Invented Award',
                'evidence' => ['title' => 'Another title from the page'],
            ],
            [
                'url' => 'https://university.edu/award',
                'host' => 'university.edu',
                'text' => 'Another title from the page.',
                'links' => [],
                'official' => true,
            ],
        );

        $this->assertNull($attributes);
        $this->assertSame(0, Scholarship::query()->count());
    }

    public function test_gemini_retries_truncated_output_with_a_shorter_excerpt_and_accepts_a_json_fence(): void
    {
        $extracted = $this->geminiExtractionFixture();
        $encoded = json_encode($extracted, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $sourceText = str_repeat('Official scholarship details and eligibility. ', 100);
        $prompts = [];
        $schemas = [];
        $requests = 0;

        Http::fake(function (Request $request) use (&$prompts, &$schemas, &$requests, $encoded) {
            $requests++;
            $prompts[] = $request->data()['contents'][0]['parts'][0]['text'];
            $schemas[] = $request->data()['generationConfig']['responseSchema'];

            return Http::response([
                'candidates' => [[
                    'finishReason' => $requests === 1 ? 'MAX_TOKENS' : 'STOP',
                    'content' => [
                        'parts' => [[
                            'text' => $requests === 1
                                ? '{"title":'
                                : "```json\n".$encoded."\n```",
                        ]],
                    ],
                ]],
            ]);
        });

        $result = app(GeminiScholarshipExtractor::class)->extract([
            'url' => 'https://university.edu/award',
            'text' => $sourceText,
            'links' => [],
        ]);

        $this->assertSame($extracted, $result);
        $this->assertSame(2, $requests);
        $this->assertLessThan(strlen($prompts[0]), strlen($prompts[1]));
        $this->assertContains('evidence', $schemas[0]['required']);
        $this->assertSame(
            array_values(array_diff($schemas[0]['required'], ['evidence'])),
            $schemas[0]['properties']['evidence']['required'],
        );
    }

    public function test_gemini_reports_truncation_after_only_one_retry(): void
    {
        $requests = 0;
        Http::fake(function () use (&$requests) {
            $requests++;

            return Http::response([
                'candidates' => [[
                    'finishReason' => 'MAX_TOKENS',
                    'content' => ['parts' => [['text' => '{"title":']]],
                ]],
            ]);
        });

        try {
            app(GeminiScholarshipExtractor::class)->extract([
                'url' => 'https://university.edu/award',
                'text' => str_repeat('Official scholarship details. ', 100),
                'links' => [],
            ]);
            $this->fail('A second truncated response should be rejected.');
        } catch (ScholarshipExtractionException $exception) {
            $this->assertSame('truncated', $exception->reasonCode);
            $this->assertStringContainsString('MAX_TOKENS', $exception->getMessage());
        }

        $this->assertSame(2, $requests);
    }

    public function test_gemini_retries_http_503_once_then_returns_the_structured_extraction(): void
    {
        $extracted = $this->geminiExtractionFixture();
        $sequence = Http::sequence()
            ->push(['error' => ['message' => 'temporarily unavailable']], 503)
            ->push([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [[
                        'text' => json_encode($extracted, JSON_THROW_ON_ERROR),
                    ]]],
                ]],
            ]);
        Http::fake(['https://generativelanguage.googleapis.com/*' => $sequence]);
        Log::spy();

        $result = app(GeminiScholarshipExtractor::class)->extract([
            'url' => 'https://university.edu/award',
            'text' => 'Official scholarship details.',
            'links' => [],
        ]);

        $this->assertSame($extracted, $result);
        Http::assertSentCount(2);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Gemini returned HTTP 503; retrying extraction once.', [
                'source_host' => 'university.edu',
                'reason' => 'http_503',
            ]);
    }

    public function test_gemini_does_not_retry_permanent_http_errors(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'invalid credentials'],
            ], 401),
        ]);

        try {
            app(GeminiScholarshipExtractor::class)->extract([
                'url' => 'https://university.edu/award',
                'text' => 'Official scholarship details.',
                'links' => [],
            ]);
            $this->fail('A permanent Gemini error should be surfaced without retry.');
        } catch (ScholarshipDiscoveryException $exception) {
            $this->assertStringContainsString('HTTP 401', $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_gemini_rejects_prose_around_json(): void
    {
        $sequence = Http::sequence()
            ->push([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => '{"title":']]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => 'Result: {"title":"Award"}']]],
                ]],
            ]);
        Http::fake(['https://generativelanguage.googleapis.com/*' => $sequence]);

        foreach (['incomplete JSON', 'prose around JSON'] as $case) {
            try {
                app(GeminiScholarshipExtractor::class)->extract([
                    'url' => 'https://university.edu/award',
                    'text' => 'Award details.',
                    'links' => [],
                ]);
                $this->fail('Incomplete JSON and prose must not be accepted: '.$case);
            } catch (ScholarshipExtractionException $exception) {
                $this->assertSame('invalid_json', $exception->reasonCode);
            }
        }

        Http::assertSentCount(2);
    }

    public function test_gemini_aligns_country_alias_to_its_exact_evidence_quote(): void
    {
        $extracted = $this->geminiExtractionFixture();
        $extracted['country'] = 'United Kingdom';
        $extracted['funding_type'] = 'fully funded';
        $extracted['benefits'] = ['tuition'];
        $extracted['evidence']['country'] = 'UK';
        $extracted['evidence']['funding_type'] = 'fully funded';
        $extracted['evidence']['benefits'] = ['tuition'];
        $source = [
            'url' => 'https://university.edu/award',
            'host' => 'university.edu',
            'text' => 'Example Award is one specific scholarship. It is fully funded and based in the UK; benefits include tuition.',
            'links' => [],
            'official' => true,
        ];
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode($extracted, JSON_THROW_ON_ERROR),
                    ]]],
                ]],
            ]),
        ]);

        $result = app(GeminiScholarshipExtractor::class)->extract($source);
        $attributes = app(ScholarshipDataValidator::class)->validatedAttributes($result, $source);

        $this->assertSame('UK', $result['country']);
        $this->assertNotNull($attributes);
        $this->assertSame('UK', $attributes['country']);
    }

    public function test_gemini_rejects_misaligned_list_evidence(): void
    {
        $extracted = $this->geminiExtractionFixture();
        $extracted['degree_levels'] = ['Masters'];
        $sequence = Http::sequence()->push([
            'candidates' => [[
                'finishReason' => 'STOP',
                'content' => ['parts' => [['text' => json_encode($extracted, JSON_THROW_ON_ERROR)]]],
            ]],
        ]);
        Http::fake(['https://generativelanguage.googleapis.com/*' => $sequence]);

        try {
            app(GeminiScholarshipExtractor::class)->extract([
                'url' => 'https://university.edu/award',
                'text' => 'Award details.',
                'links' => [],
            ]);
            $this->fail('List values without aligned evidence must be rejected.');
        } catch (ScholarshipExtractionException $exception) {
            $this->assertSame('missing_evidence', $exception->reasonCode);
        }
    }

    public function test_validator_returns_structured_rejection_reasons_without_accepting_unsupported_data(): void
    {
        $source = [
            'url' => 'https://university.edu/award',
            'host' => 'university.edu',
            'text' => 'Named Scholarship. Scholarship directory. Application deadline is soon. Example University.',
            'links' => [],
            'official' => true,
        ];
        $extracted = $this->geminiExtractionFixture();
        $extracted['title'] = 'Invented Award';
        $extracted['evidence']['title'] = 'Named Scholarship';
        $extracted['opportunity_type'] = 'directory';
        $extracted['evidence']['opportunity_type'] = 'Scholarship directory.';
        $extracted['organization'] = 'Example University';
        $extracted['evidence']['organization'] = null;
        $extracted['funding_type'] = ['fully funded'];
        $extracted['application_deadline'] = 'next month';
        $extracted['evidence']['application_deadline'] = 'Application deadline is soon.';
        $extracted['degree_levels'] = ['Masters'];
        $validator = app(ScholarshipDataValidator::class);

        $this->assertNull($validator->validatedAttributes($extracted, $source));
        $reasons = $validator->rejectionReasons($extracted, $source);

        $this->assertContains(['field' => 'title', 'reason' => 'quote_mismatch'], $reasons);
        $this->assertContains(['field' => 'opportunity_type', 'reason' => 'non_specific_page'], $reasons);
        $this->assertContains(['field' => 'organization', 'reason' => 'missing_evidence'], $reasons);
        $this->assertContains(['field' => 'funding_type', 'reason' => 'unsupported_field'], $reasons);
        $this->assertContains(['field' => 'application_deadline', 'reason' => 'invalid_date'], $reasons);
        $this->assertContains([
            'field' => 'degree_levels',
            'reason' => 'missing_evidence',
            'index' => 0,
        ], $reasons);
    }

    public function test_validator_logs_non_specific_opportunity_type_diagnostics(): void
    {
        Log::spy();
        $validator = app(ScholarshipDataValidator::class);
        $extracted = $this->geminiExtractionFixture();
        $extracted['opportunity_type'] = 'directory';
        $extracted['title'] = 'Named Award';

        $this->assertNull($validator->validatedAttributes($extracted, [
            'url' => 'https://university.edu/award',
            'host' => 'university.edu',
            'text' => 'Named Award. A specific official award.',
            'links' => [],
            'official' => true,
        ]));
        $this->assertContains(
            ['field' => 'opportunity_type', 'reason' => 'non_specific_page'],
            $validator->rejectionReasons($extracted, [
                'url' => 'https://university.edu/award',
                'host' => 'university.edu',
                'text' => 'Named Award. A specific official award.',
                'links' => [],
                'official' => true,
            ]),
        );
        Log::shouldHaveReceived('info')
            ->with('Opportunity type rejected as non-specific page.', [
                'source_host' => 'university.edu',
                'extracted_opportunity_type' => 'directory',
                'extracted_title' => 'Named Award',
                'looks_like_directory' => false,
            ]);

        $this->assertNull($validator->validatedAttributes($extracted, [
            'url' => 'https://university.edu/award',
            'host' => 'university.edu',
            'text' => 'Named Award. Scholarship directory.',
            'links' => [],
            'official' => true,
        ]));
        $this->assertContains(
            ['field' => 'opportunity_type', 'reason' => 'non_specific_page'],
            $validator->rejectionReasons($extracted, [
                'url' => 'https://university.edu/award',
                'host' => 'university.edu',
                'text' => 'Named Award. Scholarship directory.',
                'links' => [],
                'official' => true,
            ]),
        );
        Log::shouldHaveReceived('info')
            ->with('Opportunity type rejected as non-specific page.', [
                'source_host' => 'university.edu',
                'extracted_opportunity_type' => 'directory',
                'extracted_title' => 'Named Award',
                'looks_like_directory' => true,
            ]);
    }

    public function test_directory_pages_and_titles_without_substantive_details_are_rejected(): void
    {
        $validator = app(ScholarshipDataValidator::class);
        $directory = $validator->validatedAttributes(
            [
                'title' => 'Scholarship Directory',
                'opportunity_type' => 'directory',
                'evidence' => [
                    'title' => 'Scholarship Directory',
                    'opportunity_type' => 'Browse our scholarship directory.',
                ],
            ],
            [
                'url' => 'https://university.edu/scholarships',
                'host' => 'university.edu',
                'text' => 'Scholarship Directory. Browse our scholarship directory.',
                'links' => [],
                'official' => true,
            ],
        );
        $titleOnly = $validator->validatedAttributes(
            [
                'title' => 'Specific Award',
                'opportunity_type' => 'individual_scholarship',
                'evidence' => [
                    'title' => 'Specific Award',
                    'opportunity_type' => 'Specific Award',
                ],
            ],
            [
                'url' => 'https://university.edu/award',
                'host' => 'university.edu',
                'text' => 'Specific Award.',
                'links' => [],
                'official' => true,
            ],
        );

        $this->assertNull($directory);
        $this->assertNull($titleOnly);
        $this->assertSame(0, Scholarship::query()->count());
    }

    public function test_individual_awards_require_evidence_and_uncertain_current_status_stays_pending(): void
    {
        $attributes = app(ScholarshipDataValidator::class)->validatedAttributes(
            [
                'title' => 'Named Research Award',
                'organization' => 'Example University',
                'funding_type' => 'tuition support',
                'application_deadline' => null,
                'opportunity_type' => 'individual_scholarship',
                'evidence' => [
                    'title' => 'Named Research Award',
                    'organization' => 'Example University',
                    'funding_type' => 'tuition support',
                    'opportunity_type' => 'Named Research Award offers tuition support.',
                ],
            ],
            [
                'url' => 'https://university.edu/award',
                'host' => 'university.edu',
                'text' => 'Named Research Award offers tuition support. Example University.',
                'links' => [],
                'official' => true,
            ],
        );

        $this->assertNotNull($attributes);
        $this->assertSame('verified', $attributes['verification_status']);
        $this->assertSame('pending_verification', $attributes['status']);
        $this->assertSame('ai_discovery', $attributes['external_id_source']);
        $scholarship = Scholarship::create($attributes);
        $this->assertFalse($scholarship->isPubliclyAvailable());
    }

    public function test_discovery_updates_preserve_manual_origin_and_pending_review(): void
    {
        $manual = Scholarship::create([
            'title' => 'Manual Pending Scholarship',
            'description' => 'Admin-entered details.',
            'source_url' => 'https://university.edu/manual-pending',
            'external_id_source' => 'manual_admin',
            'verification_status' => 'unverified',
            'status' => 'pending_verification',
        ]);

        app(ScholarshipRecordRepository::class)->store([
            'title' => $manual->title,
            'description' => 'Updated from discovery.',
            'source_url' => $manual->source_url,
            'external_id' => null,
            'external_id_source' => 'ai_discovery',
            'verification_status' => 'verified',
            'last_verified_at' => now(),
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('scholarships', [
            'id' => $manual->id,
            'external_id_source' => 'manual_admin',
            'verification_status' => 'unverified',
            'status' => 'pending_verification',
            'description' => 'Updated from discovery.',
        ]);
    }

    public function test_expired_opportunities_are_marked_from_their_deadlines(): void
    {
        Scholarship::create([
            'title' => 'Expired Scholarship',
            'source_url' => 'https://university.edu/expired',
            'application_deadline' => today()->subDay()->toDateString(),
            'status' => 'active',
        ]);

        $updated = app(ScholarshipRecordRepository::class)->markExpired();

        $this->assertSame(1, $updated);
        $this->assertDatabaseHas('scholarships', [
            'title' => 'Expired Scholarship',
            'status' => 'expired',
        ]);
    }

    private function geminiExtractionFixture(): array
    {
        return [
            'title' => 'Example Award',
            'organization' => null,
            'country' => null,
            'description' => null,
            'funding_type' => null,
            'application_opening_date' => null,
            'application_deadline' => null,
            'official_application_url' => null,
            'external_id' => null,
            'opportunity_status' => null,
            'opportunity_type' => 'individual_scholarship',
            'degree_levels' => [],
            'eligible_nationalities' => [],
            'academic_fields' => [],
            'eligibility_requirements' => [],
            'benefits' => [],
            'evidence' => [
                'title' => 'Example Award',
                'organization' => null,
                'country' => null,
                'description' => null,
                'funding_type' => null,
                'application_opening_date' => null,
                'application_deadline' => null,
                'official_application_url' => null,
                'external_id' => null,
                'opportunity_status' => null,
                'opportunity_type' => 'Example Award is one specific scholarship.',
                'degree_levels' => [],
                'eligible_nationalities' => [],
                'academic_fields' => [],
                'eligibility_requirements' => [],
                'benefits' => [],
            ],
        ];
    }

    private function fakeSuccessfulDiscovery(
        ?callable $tavilyHandler = null,
        ?callable $geminiHandler = null,
    ): void
    {
        $text = "Graduate Research Award. Example University offers a fully funded graduate research award "
            ."for Master's degree and PhD candidates in Computer Science. The programme takes place in the UK. "
            ."Pakistani students with a "
            ."Minimum GPA of 3.0 may apply. Benefits include tuition and stipend. "
            ."Applications open on 2027-01-01. Application deadline: 2027-03-15. "
            ."Apply through the official portal.";
        $extracted = [
            'title' => 'Graduate Research Award',
            'organization' => 'Example University',
            'country' => 'UK',
            'description' => 'Example University offers a fully funded graduate research award for '
                ."Master's degree and PhD candidates in Computer Science.",
            'degree_levels' => ["Master's degree", 'PhD'],
            'eligible_nationalities' => ['Pakistani students'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['Minimum GPA of 3.0'],
            'funding_type' => 'fully funded',
            'benefits' => ['tuition', 'stipend'],
            'application_opening_date' => '2027-01-01',
            'application_deadline' => '2027-03-15',
            'official_application_url' => 'https://apply.university.edu/award',
            'external_id' => null,
            'opportunity_status' => null,
            'opportunity_type' => 'individual_scholarship',
            'evidence' => [
                'title' => 'Graduate Research Award',
                'organization' => 'Example University',
                'country' => 'in the UK',
                'description' => 'Example University offers a fully funded graduate research award for '
                    ."Master's degree and PhD candidates in Computer Science.",
                'degree_levels' => ["Master's degree", 'PhD'],
                'eligible_nationalities' => ['Pakistani students'],
                'academic_fields' => ['Computer Science'],
                'eligibility_requirements' => ['Minimum GPA of 3.0'],
                'funding_type' => 'fully funded',
                'benefits' => ['tuition', 'stipend'],
                'application_opening_date' => 'Applications open on 2027-01-01.',
                'application_deadline' => 'Application deadline: 2027-03-15.',
                'official_application_url' => 'Apply through the official portal.',
                'external_id' => null,
                'opportunity_status' => null,
                'opportunity_type' => 'Graduate Research Award. Example University offers a fully funded graduate research award for',
            ],
        ];
        $html = '<html><body><h1>Graduate Research Award</h1><p>'.$text.'</p>'
            .'<a href="https://apply.university.edu/award">Apply through the official portal</a>'
            .'</body></html>';
        $this->assertNotNull(app(ScholarshipDataValidator::class)->validatedAttributes(
            $extracted,
            [
                'url' => 'https://university.edu/scholarships/award',
                'host' => 'university.edu',
                'text' => $text,
                'links' => ['https://apply.university.edu/award'],
                'official' => true,
            ],
        ));
        $geminiResponse = $geminiHandler
            ? $geminiHandler($extracted)
            : Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => json_encode($extracted, JSON_UNESCAPED_SLASHES)]],
                    ],
                ]],
            ]);

        Http::fake([
            'https://api.tavily.com/search' => $tavilyHandler ?? Http::response([
                'results' => [
                    [
                        'title' => 'Graduate Research Award',
                        'url' => 'https://university.edu/scholarships/award',
                        'score' => 0.9,
                        'content' => 'Graduate Research Award. A fully funded Masters research award.',
                    ],
                    [
                        'title' => 'Unofficial listing',
                        'url' => 'https://student-blog.example/award',
                        'score' => 1.0,
                        'content' => 'Unofficial scholarship listing.',
                    ],
                ],
            ]),
            'https://api.tavily.com/extract' => Http::response([
                'results' => [
                    [
                        'url' => 'https://university.edu/scholarships/award',
                        'raw_content' => "# Graduate Research Award\n\n".$text."\n\n"
                            .'[Apply through the official portal]'
                            .'(https://apply.university.edu/award)',
                    ],
                ],
                'failed_results' => [],
            ]),
            'https://university.edu/robots.txt' => Http::response("User-agent: *\nAllow: /\n", 200),
            'https://university.edu/scholarships/award' => Http::response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]),
            'https://generativelanguage.googleapis.com/*' => $geminiResponse,
        ]);
    }

    private function successfulSource(string $url): array
    {
        return [
            'url' => $url,
            'host' => 'university.edu',
            'text' => "Graduate Research Award. Example University offers a fully funded graduate research award "
                ."for Master's degree and PhD candidates in Computer Science. Pakistani students with a "
                .'Minimum GPA of 3.0 may apply. Benefits include tuition and stipend. '
                .'Applications open on 2027-01-01. Application deadline: 2027-03-15. '
                .'Apply through the official portal.',
            'links' => ['https://apply.university.edu/award'],
            'official' => true,
        ];
    }

    private function createMatchingScholarship(array $attributes = []): Scholarship
    {
        static $counter = 0;
        $counter++;

        return Scholarship::create(array_merge([
            'title' => 'Matching Computer Science Award '.$counter,
            'organization' => 'Example University',
            'country' => 'Germany',
            'description' => 'A fully funded Computer Science scholarship.',
            'degree_levels' => ['masters', 'phd'],
            'eligible_nationalities' => ['Pakistani students'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['Minimum GPA of 3.0'],
            'funding_type' => 'fully funded',
            'benefits' => ['tuition', 'stipend'],
            'application_deadline' => '2027-03-15',
            'official_application_url' => 'https://apply.example.edu/award-'.$counter,
            'source_url' => 'https://example.edu/award-'.$counter,
            'verification_status' => 'verified',
            'last_verified_at' => now(),
            'status' => 'active',
        ], $attributes));
    }
}
