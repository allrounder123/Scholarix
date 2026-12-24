<?php

namespace Tests\Feature;

use App\Models\Scholarship;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScholarshipDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_scholarships_persist_structured_fields_dates_and_saved_user_relationships(): void
    {
        $user = User::factory()->create();
        $scholarship = Scholarship::create([
            'title' => 'Graduate Research Award',
            'organization' => 'Example University',
            'country' => 'United States',
            'description' => 'Funding for graduate research.',
            'degree_levels' => ['masters', 'phd'],
            'eligible_nationalities' => ['Pakistan'],
            'academic_fields' => ['Computer Science'],
            'eligibility_requirements' => ['Minimum GPA of 3.0'],
            'funding_type' => 'fully_funded',
            'benefits' => ['tuition', 'stipend'],
            'application_opening_date' => '2030-01-01',
            'application_deadline' => '2030-03-15',
            'official_application_url' => 'https://university.example/apply',
            'source_url' => 'https://university.example/graduate-research-award',
        ]);

        $user->scholarships()->attach($scholarship);
        $scholarship->refresh();

        $this->assertSame(['masters', 'phd'], $scholarship->degree_levels);
        $this->assertSame(['Pakistan'], $scholarship->eligible_nationalities);
        $this->assertSame('2030-03-15', $scholarship->application_deadline->toDateString());
        $this->assertTrue($scholarship->users->contains($user));
        $this->assertTrue($user->scholarships->contains($scholarship));
        $this->assertSame('unverified', $scholarship->verification_status);
        $this->assertSame('pending_verification', $scholarship->status);
    }

    public function test_same_title_and_source_url_cannot_be_added_twice(): void
    {
        $attributes = [
            'title' => 'Graduate Research Award',
            'source_url' => 'https://university.example/graduate-research-award',
        ];

        Scholarship::create($attributes);

        $this->expectException(QueryException::class);
        Scholarship::create($attributes);
    }

    public function test_external_identifiers_are_unique_within_their_source_namespace(): void
    {
        Scholarship::create([
            'title' => 'Graduate Research Award',
            'source_url' => 'https://university.example/award',
            'external_id_source' => 'university.example',
            'external_id' => 'award-42',
        ]);

        Scholarship::create([
            'title' => 'Different Award',
            'source_url' => 'https://another-university.example/award',
            'external_id_source' => 'another-university.example',
            'external_id' => 'award-42',
        ]);

        $this->expectException(QueryException::class);
        Scholarship::create([
            'title' => 'Graduate Research Award',
            'source_url' => 'https://university.example/award-updated',
            'external_id_source' => 'university.example',
            'external_id' => 'award-42',
        ]);
    }
}
