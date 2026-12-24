<?php

namespace Tests\Feature;

use App\Models\Scholarship;
use App\Models\User;
use App\Services\Scholarships\ScholarshipSearchQueryParser;
use Database\Seeders\OfficialScholarshipSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OfficialScholarshipSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tavily.key' => null,
            'services.gemini.key' => null,
        ]);
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-13'));
        $this->seed(OfficialScholarshipSeeder::class);
        $this->student = User::factory()->create();
    }

    public function test_requested_queries_return_route_level_counts_from_official_records(): void
    {
        $cases = [
            'scholarships for Pakistani students' => 12,
            'fully funded scholarships' => 9,
            'Masters scholarships in UK' => 2,
            'scholarships for undergraduate students' => 1,
            'international scholarships' => 10,
            'computer science scholarships' => 1,
            'scholarships in Germany' => 1,
            'PhD scholarships' => 6,
            'scholarships for female students' => 0,
            'scholarships with IELTS requirement' => 0,
            'scholarships without IELTS' => 1,
            'scholarships for Pakistani students in USA' => 2,
        ];
        $actualCounts = [];

        foreach ($cases as $query => $expectedCount) {
            $response = $this->actingAs($this->student)
                ->get(route('scholarships', ['q' => $query]));

            $response->assertOk();
            $actualCount = $response->viewData('scholarships')->total();

            fwrite(STDOUT, sprintf("%s\t%d\n", $query, $actualCount));
            if ($query === 'scholarships for Pakistani students in USA') {
                $this->assertEqualsCanonicalizing([
                    'Joint Japan/World Bank Graduate Scholarship Program - 2027 Window 1',
                    'Joint Japan/World Bank Graduate Scholarship Program - 2027 Window 2',
                ], $response->viewData('scholarships')->pluck('title')->all());
            }

            $actualCounts[$query] = $actualCount;
        }

        $this->assertSame($cases, $actualCounts);
    }

    public function test_dropdown_filters_work_independently_and_in_combination(): void
    {
        $cases = [
            [['country' => 'United Kingdom'], 2],
            [['nationality' => 'Pakistani'], 12],
            [['degree_level' => 'masters'], 8],
            [['academic_field' => 'Computer Science'], 1],
            [[
                'country' => 'United Kingdom',
                'nationality' => 'Pakistani',
                'degree_level' => 'masters',
                'funding_type' => 'partially_funded',
            ], 1],
            [['country' => 'United Kingdom', 'q' => ''], 2],
        ];
        $expectedCounts = [];
        $actualCounts = [];

        foreach ($cases as [$filters, $expectedCount]) {
            $response = $this->actingAs($this->student)
                ->get(route('scholarships', $filters));

            $response->assertOk();
            $actualCount = $response->viewData('scholarships')->total();
            $filterLabel = json_encode($filters);

            fwrite(STDOUT, sprintf("%s\t%d\n", json_encode($filters), $actualCount));
            $expectedCounts[$filterLabel] = $expectedCount;
            $actualCounts[$filterLabel] = $actualCount;
        }

        $this->assertSame($expectedCounts, $actualCounts);
    }

    public function test_phase_six_natural_language_queries_ignore_filler_and_trailing_punctuation(): void
    {
        $parser = app(ScholarshipSearchQueryParser::class);
        $cases = [
            [
                'query' => "I am a Pakistani student looking for fully funded master's scholarships in the UK.",
                'count' => 0,
                'titles' => [],
                'criteria' => [
                    'country_terms' => 'United Kingdom',
                    'nationality_terms' => 'Pakistani',
                    'degree_levels' => ['masters'],
                    'funding_types' => ['fully_funded'],
                    'keywords' => [],
                ],
            ],
            [
                'query' => 'Find computer science scholarships for Pakistani students in Germany.',
                'count' => 0,
                'titles' => [],
                'criteria' => [
                    'country_terms' => 'Germany',
                    'nationality_terms' => 'Pakistani',
                    'academic_fields' => ['Computer Science'],
                    'keywords' => [],
                ],
            ],
            [
                'query' => 'I want fully funded PhD scholarships in the USA.',
                'count' => 0,
                'titles' => [],
                'criteria' => [
                    'country_terms' => 'United States',
                    'degree_levels' => ['phd'],
                    'funding_types' => ['fully_funded'],
                    'keywords' => [],
                ],
            ],
            [
                'query' => 'Find undergraduate scholarships for international students.',
                'count' => 1,
                'titles' => ['University of Bristol Think Big Scholarships - 2027 Entry'],
                'criteria' => [
                    'degree_levels' => ['undergraduate'],
                    'nationality_terms' => 'International',
                    'keywords' => [],
                ],
            ],
            [
                'query' => "Are there master's scholarships in the UK without IELTS?",
                'count' => 0,
                'titles' => [],
                'criteria' => [
                    'country_terms' => 'United Kingdom',
                    'degree_levels' => ['masters'],
                    'ielts_requirement' => 'not_required',
                    'keywords' => [],
                ],
            ],
            [
                'query' => 'Find scholarships for Pakistani women pursuing postgraduate studies.',
                'count' => 0,
                'titles' => [],
                'criteria' => [
                    'nationality_terms' => 'Pakistani',
                    'degree_levels' => ['postgraduate'],
                    'keywords' => ['women', 'female', 'woman'],
                ],
            ],
            [
                'query' => "Pakistani students looking for fully funded master's scholarships in the UK",
                'count' => 0,
                'titles' => [],
                'criteria' => [
                    'country_terms' => 'United Kingdom',
                    'nationality_terms' => 'Pakistani',
                    'degree_levels' => ['masters'],
                    'funding_types' => ['fully_funded'],
                    'keywords' => [],
                ],
            ],
        ];

        foreach ($cases as $case) {
            $criteria = $parser->parse($case['query']);

            foreach ($case['criteria'] as $key => $expected) {
                $actual = $criteria[$key];

                if (in_array($key, ['country_terms', 'nationality_terms'], true)) {
                    $this->assertContains($expected, $actual, $case['query']);
                } else {
                    $this->assertSame($expected, $actual, $case['query']);
                }
            }

            $results = $this->actingAs($this->student)
                ->get(route('scholarships', ['q' => $case['query']]))
                ->assertOk()
                ->viewData('scholarships');

            $this->assertSame($case['count'], $results->total(), $case['query']);
            $this->assertSame($case['titles'], $results->getCollection()->pluck('title')->all(), $case['query']);
        }
    }

    public function test_discover_does_not_list_everything_and_available_opportunities_are_paginated(): void
    {
        $response = $this->actingAs($this->student)
            ->get(route('scholarships', ['sort' => 'deadline_soonest']));

        $response->assertOk();
        $this->assertSame(0, $response->viewData('scholarships')->total());
        $response->assertSee('Browse available opportunities')
            ->assertDontSee('EPFL Master Excellence Fellowship - 2027 Intake');

        $available = $this->actingAs($this->student)
            ->get(route('opportunities.available'));
        $available->assertOk()
            ->assertSee('Available Opportunities')
            ->assertSee('Official source')
            ->assertSee('Official application');
        $firstPage = $available->viewData('scholarships');
        $this->assertSame(14, $firstPage->total());
        $this->assertSame(2, $firstPage->lastPage());
        $this->assertSame(
            'EPFL Master Excellence Fellowship - 2027 Intake',
            $firstPage->items()[0]->title,
        );

        $secondPage = $this->actingAs($this->student)
            ->get(route('opportunities.available', ['page' => 2]))
            ->viewData('scholarships');
        $this->assertCount(2, $secondPage->items());

        $emptyResponse = $this->actingAs($this->student)
            ->get(route('scholarships', ['q' => 'qzxvneedle']));
        $emptyResponse->assertOk()
            ->assertSee('No matching opportunities found');
        $this->assertSame(0, $emptyResponse->viewData('scholarships')->total());
    }

    public function test_available_opportunities_hide_immediately_after_their_deadlines(): void
    {
        $sameDeadlineDay = $this->actingAs($this->student)
            ->get(route('opportunities.available'))
            ->viewData('scholarships');
        $this->assertSame(14, $sameDeadlineDay->total());

        $this->travelTo(Carbon::parse('2026-12-16'));
        $afterEpflDeadline = $this->actingAs($this->student)
            ->get(route('opportunities.available'))
            ->viewData('scholarships');
        $this->assertSame(13, $afterEpflDeadline->total());
        $this->assertFalse($afterEpflDeadline->getCollection()->contains(
            'title',
            'EPFL Master Excellence Fellowship - 2027 Intake',
        ));
    }

    public function test_available_opportunities_exclude_unverified_unpublished_and_expired_records(): void
    {
        foreach ([
            ['Pending Publication Award', 'verified', 'pending_verification', today()->addDays(10)->toDateString()],
            ['Unpublished Award', 'verified', 'archived', today()->addDays(10)->toDateString()],
            ['Expired Award', 'verified', 'active', today()->subDay()->toDateString()],
            ['Unverified Active Award', 'unverified', 'active', today()->addDays(10)->toDateString()],
        ] as [$title, $verificationStatus, $status, $deadline]) {
            Scholarship::query()->create([
                'title' => $title,
                'source_url' => 'https://example.test/'.$title,
                'verification_status' => $verificationStatus,
                'status' => $status,
                'application_deadline' => $deadline,
            ]);
        }

        $results = $this->actingAs($this->student)
            ->get(route('opportunities.available'))
            ->assertOk()
            ->viewData('scholarships');

        $this->assertSame(14, $results->total());
        foreach (['Pending Publication Award', 'Unpublished Award', 'Expired Award', 'Unverified Active Award'] as $title) {
            $this->assertFalse($results->getCollection()->contains('title', $title));
        }
    }
}
