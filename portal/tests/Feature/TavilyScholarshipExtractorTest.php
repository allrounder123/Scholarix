<?php

namespace Tests\Feature;

use App\Services\Scholarships\ScholarshipDiscoveryException;
use App\Services\Scholarships\TavilyScholarshipExtractor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TavilyScholarshipExtractorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tavily.key' => 'test-tavily-key',
            'scholarship_discovery.timeout' => 20,
        ]);
        Http::preventStrayRequests();
    }

    public function test_extracts_explicit_fields_and_keeps_missing_fields_null(): void
    {
        Http::fake([
            'https://api.tavily.com/extract' => Http::response([
                'results' => [
                    [
                        'url' => 'https://university.edu/award',
                        'raw_content' => "# Graduate Research Award\n\n"
                            ."A scholarship award for Masters students.\n\n"
                            ."Country: United Kingdom\n\n"
                            ."Eligible nationalities: International students\n\n"
                            ."Eligibility: Applicants must hold a Bachelor's degree.\n\n"
                            ."Funding: £20,000 per year\n\n"
                            ."Application deadline: 15 March 2027\n\n"
                            ."[Apply now](https://apply.university.edu/award)",
                    ],
                    [
                        'url' => 'https://university.edu/general',
                        'raw_content' => "# General Scholarship\n\n"
                            ."This is a scholarship opportunity with limited details.",
                    ],
                ],
                'failed_results' => [],
            ]),
        ]);

        $extracted = app(TavilyScholarshipExtractor::class)->extract([
            'https://university.edu/award',
            'https://university.edu/general',
        ], 'Masters scholarships in UK');

        $this->assertSame(
            'Graduate Research Award',
            $extracted['https://university.edu/award']['title'],
        );
        $this->assertContains(
            "Master's",
            $extracted['https://university.edu/award']['degree_levels'],
        );
        $this->assertNotContains(
            "Master's / Postgraduate",
            $extracted['https://university.edu/award']['degree_levels'],
        );
        $this->assertSame(
            'United Kingdom',
            $extracted['https://university.edu/award']['country'],
        );
        $this->assertSame(
            ['International'],
            $extracted['https://university.edu/award']['eligible_nationalities'],
        );
        $this->assertSame(
            ["Applicants must hold a Bachelor's degree."],
            $extracted['https://university.edu/award']['eligibility_requirements'],
        );
        $this->assertSame(
            '£20,000 per year',
            $extracted['https://university.edu/award']['funding_amount'],
        );
        $this->assertSame(
            '2027-03-15',
            $extracted['https://university.edu/award']['application_deadline'],
        );
        $this->assertSame(
            'https://apply.university.edu/award',
            $extracted['https://university.edu/award']['official_application_url'],
        );
        $this->assertNull($extracted['https://university.edu/general']['country']);
        $this->assertNull($extracted['https://university.edu/general']['degree_levels']);
        $this->assertNull($extracted['https://university.edu/general']['eligibility_requirements']);
        $this->assertNull($extracted['https://university.edu/general']['funding_amount']);
        $this->assertNull($extracted['https://university.edu/general']['application_deadline']);
        $this->assertNull($extracted['https://university.edu/general']['official_application_url']);
        Http::assertSent(fn (Request $request): bool =>
            $request->url() === 'https://api.tavily.com/extract'
                && $request->data()['extract_depth'] === 'basic'
                && $request->data()['format'] === 'markdown'
                && count($request->data()['urls']) === 2
        );
    }

    public function test_failed_extract_results_return_no_extracted_details(): void
    {
        Http::fake([
            'https://api.tavily.com/extract' => Http::response([
                'results' => [],
                'failed_results' => [
                    ['url' => 'https://university.edu/blocked', 'error' => 'blocked'],
                ],
            ]),
        ]);

        $this->assertSame([], app(TavilyScholarshipExtractor::class)->extract([
            'https://university.edu/blocked',
        ], 'Masters scholarships'));
    }

    public function test_uk_country_evidence_and_title_cleanup_are_regressed(): void
    {
        Http::fake([
            'https://api.tavily.com/extract' => Http::response([
                'results' => [
                    [
                        'url' => 'https://www.ox.ac.uk/clarendon',
                        'raw_content' => "# 20) University of Oxford Clarendon Scholarships (UK)\n\n"
                            ."A scholarship for Masters students.",
                    ],
                    [
                        'url' => 'https://www.gov.uk/chevening',
                        'raw_content' => "# Chevening Scholarships\n\n"
                            ."The UK government's global scholarship programme.",
                    ],
                    [
                        'url' => 'https://www.gov.uk/commonwealth',
                        'raw_content' => "# Commonwealth Masters Scholarships\n\n"
                            ."Study in the United Kingdom.",
                    ],
                    [
                        'url' => 'https://www.leeds.ac.uk/scholarships',
                        'raw_content' => "# University of Leeds Scholarships\n\n"
                            ."A Masters scholarship for students in the UK.",
                    ],
                    [
                        'url' => 'https://www.example.edu/award',
                        'raw_content' => "# 2027 - Masters Scholarship\n\n"
                            ."A scholarship for Masters students.",
                    ],
                    [
                        'url' => 'https://www.leeds.ac.uk/no-evidence',
                        'raw_content' => "# University of Leeds General Page\n\n"
                            ."A general university page.",
                    ],
                ],
            ]),
        ]);

        $extracted = app(TavilyScholarshipExtractor::class)->extract([
            'https://www.ox.ac.uk/clarendon',
            'https://www.gov.uk/chevening',
            'https://www.gov.uk/commonwealth',
            'https://www.leeds.ac.uk/scholarships',
            'https://www.example.edu/award',
            'https://www.leeds.ac.uk/no-evidence',
        ], 'Masters scholarships');

        $this->assertSame(
            'United Kingdom',
            $extracted['https://www.ox.ac.uk/clarendon']['country'],
        );
        $this->assertSame(
            'University of Oxford Clarendon Scholarships (UK)',
            $extracted['https://www.ox.ac.uk/clarendon']['title'],
        );
        $this->assertSame(
            'United Kingdom',
            $extracted['https://www.gov.uk/chevening']['country'],
        );
        $this->assertSame(
            'United Kingdom',
            $extracted['https://www.gov.uk/commonwealth']['country'],
        );
        $this->assertSame(
            'United Kingdom',
            $extracted['https://www.leeds.ac.uk/scholarships']['country'],
        );
        $this->assertSame(
            '2027 - Masters Scholarship',
            $extracted['https://www.example.edu/award']['title'],
        );
        $this->assertNull(
            $extracted['https://www.example.edu/award']['country'],
        );
        $this->assertNull(
            $extracted['https://www.leeds.ac.uk/no-evidence']['country'],
        );
    }

    public function test_deadline_preserves_explicit_year_and_rejects_ambiguous_dates(): void
    {
        Http::fake([
            'https://api.tavily.com/extract' => Http::response([
                'results' => [
                    [
                        'url' => 'https://university.edu/award-2026',
                        'raw_content' => "# 2026 Award\n\nApplication deadline: 15 March 2026",
                    ],
                    [
                        'url' => 'https://university.edu/award-ambiguous',
                        'raw_content' => "# Ambiguous Award\n\nApplication deadline: 15 March",
                    ],
                ],
            ]),
        ]);

        $extracted = app(TavilyScholarshipExtractor::class)->extract([
            'https://university.edu/award-2026',
            'https://university.edu/award-ambiguous',
        ], 'Masters scholarships');

        $this->assertSame(
            '2026-03-15',
            $extracted['https://university.edu/award-2026']['application_deadline'],
        );
        $this->assertNull(
            $extracted['https://university.edu/award-ambiguous']['application_deadline'],
        );
    }

    public function test_extract_api_error_is_reported_without_exposing_the_key(): void
    {
        Http::fake([
            'https://api.tavily.com/extract' => Http::response([], 500),
        ]);

        try {
            app(TavilyScholarshipExtractor::class)->extract([
                'https://university.edu/award',
            ], 'Masters scholarships');
            $this->fail('Extraction should fail for an unsuccessful provider response.');
        } catch (ScholarshipDiscoveryException $exception) {
            $this->assertStringContainsString('HTTP 500', $exception->getMessage());
            $this->assertStringNotContainsString('test-tavily-key', $exception->getMessage());
        }
    }
}
