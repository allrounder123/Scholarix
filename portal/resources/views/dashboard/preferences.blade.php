@extends('layouts.dashboard')

@section('title', 'Academic Preferences')

@section('content')
    <div class="container py-4 py-lg-5">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <p class="sh-eyebrow mb-2">Personalize your matches</p>
                <h1 class="h2 mb-1">Academic preferences</h1>
                <p class="text-muted mb-0">Your preferences are private to your account and help tailor recommendations.</p>
            </div>
            <a href="{{ route('dashboard') }}" class="btn btn-outline-primary">Back to dashboard</a>
        </header>

        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <p class="fw-semibold mb-1">Your profile could not be saved.</p>
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="sh-panel sh-dashboard-section" aria-labelledby="preferences-heading">
            <h2 class="visually-hidden" id="preferences-heading">Update your academic profile</h2>
            <form method="POST" action="{{ route('dashboard.profile.update') }}" data-loading-form>
                @csrf
                @method('PUT')
                <fieldset id="academic-preference-fields" class="border-0 p-0 m-0" @disabled(! $errors->any())>
                    <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="name" class="form-label">Name</label>
                        <input id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                            value="{{ old('name', $student->name) }}" required maxlength="255">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="nationality" class="form-label">Nationality</label>
                        <input id="nationality" name="nationality"
                            class="form-control @error('nationality') is-invalid @enderror"
                            value="{{ old('nationality', $student->nationality) }}" maxlength="100">
                        @error('nationality')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="education_level" class="form-label">Current education level</label>
                        <select id="education_level" name="education_level"
                            class="form-select @error('education_level') is-invalid @enderror">
                            <option value="">Select your level</option>
                            @foreach($educationLevels as $value => $label)
                                <option value="{{ $value }}" @selected(old('education_level', $student->education_level) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('education_level')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="specific_degree" class="form-label">Specific degree or program</label>
                        <input id="specific_degree" name="specific_degree"
                            class="form-control @error('specific_degree') is-invalid @enderror"
                            value="{{ old('specific_degree', $student->specific_degree) }}"
                            placeholder="e.g. BSc Computer Science" maxlength="150">
                        @error('specific_degree')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="academic_field" class="form-label">Academic field</label>
                        <input id="academic_field" name="academic_field"
                            class="form-control @error('academic_field') is-invalid @enderror"
                            list="profile-academic-fields"
                            value="{{ old('academic_field', $student->academic_field) }}"
                            placeholder="e.g. Computer Science" maxlength="150">
                        <datalist id="profile-academic-fields">
                            @foreach($academicFields as $field)
                                <option value="{{ $field }}"></option>
                            @endforeach
                        </datalist>
                        @error('academic_field')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="cgpa" class="form-label">CGPA (4.0 scale)</label>
                        <input id="cgpa" name="cgpa" type="number" min="0" max="4" step="0.01"
                            class="form-control @error('cgpa') is-invalid @enderror"
                            value="{{ old('cgpa', $student->cgpa) }}">
                        @error('cgpa')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="preferred_study_country" class="form-label">Preferred Study Country</label>
                        <select id="preferred_study_country" name="preferred_study_country"
                            class="form-select @error('preferred_study_country') is-invalid @enderror">
                            <option value="">Select a country</option>
                            @foreach($countries as $country)
                                <option value="{{ $country }}"
                                    @selected(old('preferred_study_country', $student->country_preferences[0] ?? '') === $country)>
                                    {{ $country }}
                                </option>
                            @endforeach
                        </select>
                        @if(count($student->country_preferences ?? []) > 1)
                            <div class="form-text">Other saved countries: {{ implode(', ', array_slice($student->country_preferences, 1)) }}</div>
                        @endif
                        @error('preferred_study_country')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <fieldset class="border rounded-3 bg-white p-3">
                            <legend class="form-label text-primary fw-bold">Preferred degree levels</legend>
                            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-2">
                                @foreach($degreeLevels as $value => $option)
                                    <div class="col">
                                        <div class="form-check">
                                            <input id="preferred-degree-{{ $value }}" name="preferred_degree_levels[]"
                                                type="checkbox" value="{{ $value }}" class="form-check-input"
                                                @checked(in_array($value, old('preferred_degree_levels', $selectedPreferredDegreeLevels), true))>
                                            <label for="preferred-degree-{{ $value }}" class="form-check-label">{{ $option['label'] }}</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @error('preferred_degree_levels')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                            @error('preferred_degree_levels.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                        </fieldset>
                    </div>
                    <div class="col-12 col-md-6">
                        <fieldset class="border rounded-3 bg-white p-3 h-100">
                            <legend class="form-label text-primary fw-bold">Preferred funding types</legend>
                            <div class="d-grid gap-2">
                                @foreach($fundingTypes as $value => $option)
                                    <div class="form-check">
                                        <input id="preferred-funding-{{ $value }}" name="preferred_funding_types[]"
                                            type="checkbox" value="{{ $value }}" class="form-check-input"
                                            @checked(in_array($value, old('preferred_funding_types', $student->preferred_funding_types ?? []), true))>
                                        <label for="preferred-funding-{{ $value }}" class="form-check-label">{{ $option['label'] }}</label>
                                    </div>
                                @endforeach
                            </div>
                            @error('preferred_funding_types')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                            @error('preferred_funding_types.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                        </fieldset>
                    </div>
                    <div class="col-12 col-md-6">
                        <fieldset class="border rounded-3 bg-white p-3 h-100">
                            <legend class="form-label text-primary fw-bold">Language test status</legend>
                            <div class="mb-3">
                                <label for="language_test" class="form-label small">Test</label>
                                <select id="language_test" name="language_test"
                                    class="form-select @error('language_test') is-invalid @enderror">
                                    <option value="">Not provided</option>
                                    @foreach($languageTests as $value => $label)
                                        <option value="{{ $value }}" @selected(old('language_test', $student->language_test) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('language_test')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <label for="language_test_status" class="form-label small">Status</label>
                            <select id="language_test_status" name="language_test_status"
                                class="form-select @error('language_test_status') is-invalid @enderror">
                                <option value="">Not provided</option>
                                @foreach($languageTestStatuses as $value => $label)
                                    <option value="{{ $value }}" @selected(old('language_test_status', $student->language_test_status) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('language_test_status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <p class="form-text mb-0 mt-2">Used only when a source explicitly states a matching test requirement.</p>
                        </fieldset>
                    </div>
                    </div>
                </fieldset>
                <div class="d-flex gap-2 mt-3">
                    <button id="edit-academic-preferences" type="button"
                        class="btn btn-outline-primary {{ $errors->any() ? 'd-none' : '' }}">Edit Preferences</button>
                    <button id="save-academic-preferences" type="submit"
                        class="btn btn-primary {{ $errors->any() ? '' : 'd-none' }}"
                        data-loading-text="Saving preferences...">Save/Update Preferences</button>
                </div>
            </form>
        </section>
    </div>
    <script>
        document.getElementById('edit-academic-preferences')?.addEventListener('click', function () {
            document.getElementById('academic-preference-fields').disabled = false;
            this.classList.add('d-none');
            document.getElementById('save-academic-preferences').classList.remove('d-none');
        });
    </script>
@endsection
