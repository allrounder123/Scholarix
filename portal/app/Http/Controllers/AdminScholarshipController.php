<?php

namespace App\Http\Controllers;

use App\Models\Scholarship;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminScholarshipController extends Controller
{
    public function index(): View
    {
        return view('admin.scholarships.index', [
            'scholarships' => Scholarship::query()
                ->orderByDesc('updated_at')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.scholarships.form', [
            'scholarship' => new Scholarship([
                'verification_status' => 'unverified',
                'status' => 'pending_verification',
            ]),
            'degreeLevels' => config('scholarship_search.degree_levels'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->validatedAttributes($request);
        $attributes['external_id_source'] = 'manual_admin';

        Scholarship::query()->create($attributes);

        return redirect()->route('admin.scholarships.index')
            ->with('status', 'Scholarship added. It remains unpublished until verified and published.');
    }

    public function edit(Scholarship $scholarship): View
    {
        return view('admin.scholarships.form', [
            'scholarship' => $scholarship,
            'degreeLevels' => config('scholarship_search.degree_levels'),
        ]);
    }

    public function update(Request $request, Scholarship $scholarship): RedirectResponse
    {
        $scholarship->update($this->validatedAttributes($request, $scholarship));

        return redirect()->route('admin.scholarships.index')
            ->with('status', 'Scholarship updated.');
    }

    public function destroy(Scholarship $scholarship): RedirectResponse
    {
        $scholarship->delete();

        return redirect()->route('admin.scholarships.index')
            ->with('status', 'Scholarship deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedAttributes(Request $request, ?Scholarship $scholarship = null): array
    {
        $titleRule = Rule::unique('scholarships', 'title')
            ->where(fn (QueryBuilder $query) => $query->where('source_url', $request->input('source_url')));

        if ($scholarship !== null) {
            $titleRule->ignore($scholarship->getKey());
        }

        $rules = [
            'title' => ['required', 'string', 'max:255', $titleRule],
            'organization' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:10000'],
            'degree_levels_present' => ['required', 'accepted'],
            'degree_levels' => ['sometimes', 'array', 'max:'.count(config('scholarship_search.degree_levels'))],
            'degree_levels.*' => [
                'string',
                Rule::in(array_keys(config('scholarship_search.degree_levels'))),
                'distinct',
            ],
            'eligible_nationalities_text' => ['nullable', 'string', 'max:5000'],
            'academic_fields_text' => ['nullable', 'string', 'max:5000'],
            'eligibility_requirements_text' => ['nullable', 'string', 'max:10000'],
            'funding_type' => ['nullable', 'string', 'max:150'],
            'benefits_text' => ['nullable', 'string', 'max:5000'],
            'application_opening_date' => ['nullable', 'date_format:Y-m-d'],
            'application_deadline' => ['nullable', 'date_format:Y-m-d'],
            'official_application_url' => ['nullable', 'url', 'starts_with:https://', 'max:2048'],
            'source_url' => ['required', 'url', 'starts_with:https://', 'max:2048'],
            'verification_status' => ['required', Rule::in(['verified', 'unverified'])],
            'status' => ['required', Rule::in([
                'active',
                'upcoming',
                'pending_verification',
                'archived',
                'expired',
            ])],
        ];

        if ($request->input('verification_status') === 'verified') {
            $rules['source_reviewed'] = ['required', 'accepted'];
        }

        $validated = $request->validate($rules);
        $validated['degree_levels'] = $validated['degree_levels'] ?? [];
        unset($validated['degree_levels_present']);

        if (
            in_array($validated['status'], ['active', 'upcoming'], true)
            && $validated['verification_status'] !== 'verified'
        ) {
            throw ValidationException::withMessages([
                'verification_status' => 'Verify the official source before publishing this scholarship.',
            ]);
        }

        foreach ([
            'eligible_nationalities_text' => 'eligible_nationalities',
            'academic_fields_text' => 'academic_fields',
            'eligibility_requirements_text' => 'eligibility_requirements',
            'benefits_text' => 'benefits',
        ] as $input => $column) {
            $validated[$column] = array_values(array_filter(
                array_map('trim', preg_split('/\R/u', $validated[$input] ?? '') ?: []),
                fn (string $value): bool => $value !== '',
            ));
            unset($validated[$input]);
        }

        unset($validated['source_reviewed']);
        $validated['last_verified_at'] = $validated['verification_status'] === 'verified' ? now() : null;

        return $validated;
    }
}
