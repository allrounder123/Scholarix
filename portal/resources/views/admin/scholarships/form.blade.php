@extends('layouts.admin')

@php($isEditing = $scholarship->exists)

@section('title', $isEditing ? 'Edit scholarship' : 'Add scholarship')

@section('content')
    <div class="container py-4 py-lg-5">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <p class="sh-eyebrow mb-2">Scholarix administration</p>
                <h1 class="h2 mb-1">{{ $isEditing ? 'Edit scholarship' : 'Add scholarship' }}</h1>
                <p class="text-muted mb-0">Verify the official source before marking a record verified or publishing it.</p>
            </div>
            <a href="{{ route('admin.scholarships.index') }}" class="btn btn-outline-primary">Back to records</a>
        </header>

        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <p class="fw-semibold mb-1">Please review the highlighted information.</p>
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="sh-panel p-3 p-lg-4">
            <form method="POST"
                action="{{ $isEditing ? route('admin.scholarships.update', $scholarship) : route('admin.scholarships.store') }}">
                @csrf
                @if($isEditing)
                    @method('PUT')
                @endif

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="title" class="form-label">Scholarship title <span class="text-danger">*</span></label>
                        <input id="title" name="title" required maxlength="255"
                            class="form-control @error('title') is-invalid @enderror"
                            value="{{ old('title', $scholarship->title) }}">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="organization" class="form-label">Organization / provider</label>
                        <input id="organization" name="organization" maxlength="255"
                            class="form-control @error('organization') is-invalid @enderror"
                            value="{{ old('organization', $scholarship->organization) }}">
                        @error('organization')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="country" class="form-label">Study country / location</label>
                        <input id="country" name="country" maxlength="100"
                            class="form-control @error('country') is-invalid @enderror"
                            value="{{ old('country', $scholarship->country) }}">
                        @error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="funding_type" class="form-label">Funding type</label>
                        <input id="funding_type" name="funding_type" maxlength="150"
                            class="form-control @error('funding_type') is-invalid @enderror"
                            value="{{ old('funding_type', $scholarship->funding_type) }}">
                        @error('funding_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <fieldset class="border rounded-3 bg-white p-3">
                            <legend class="form-label text-primary fw-bold">Degree levels</legend>
                            <input type="hidden" name="degree_levels_present" value="1">
                            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-2">
                                @foreach($degreeLevels as $value => $option)
                                    <div class="col">
                                        <div class="form-check">
                                            <input id="scholarship-degree-{{ $value }}" name="degree_levels[]"
                                                type="checkbox" value="{{ $value }}" class="form-check-input"
                                                @checked(in_array($value, old('degree_levels', $scholarship->degree_levels ?? []), true))>
                                            <label for="scholarship-degree-{{ $value }}" class="form-check-label">{{ $option['label'] }}</label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @error('degree_levels')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                            @error('degree_levels.*')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                        </fieldset>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="eligible_nationalities_text" class="form-label">Eligible nationalities <span class="small text-muted">(one per line)</span></label>
                        <textarea id="eligible_nationalities_text" name="eligible_nationalities_text" rows="4" class="form-control @error('eligible_nationalities_text') is-invalid @enderror">{{ old('eligible_nationalities_text', implode("\n", $scholarship->eligible_nationalities ?? [])) }}</textarea>
                        @error('eligible_nationalities_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="academic_fields_text" class="form-label">Academic fields <span class="small text-muted">(one per line)</span></label>
                        <textarea id="academic_fields_text" name="academic_fields_text" rows="4" class="form-control @error('academic_fields_text') is-invalid @enderror">{{ old('academic_fields_text', implode("\n", $scholarship->academic_fields ?? [])) }}</textarea>
                        @error('academic_fields_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="description" class="form-label">Description</label>
                        <textarea id="description" name="description" rows="4" maxlength="10000" class="form-control @error('description') is-invalid @enderror">{{ old('description', $scholarship->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="eligibility_requirements_text" class="form-label">Eligibility criteria <span class="small text-muted">(one per line)</span></label>
                        <textarea id="eligibility_requirements_text" name="eligibility_requirements_text" rows="4" class="form-control @error('eligibility_requirements_text') is-invalid @enderror">{{ old('eligibility_requirements_text', implode("\n", $scholarship->eligibility_requirements ?? [])) }}</textarea>
                        @error('eligibility_requirements_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="benefits_text" class="form-label">Benefits <span class="small text-muted">(one per line)</span></label>
                        <textarea id="benefits_text" name="benefits_text" rows="3" class="form-control @error('benefits_text') is-invalid @enderror">{{ old('benefits_text', implode("\n", $scholarship->benefits ?? [])) }}</textarea>
                        @error('benefits_text')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="application_opening_date" class="form-label">Application opening date</label>
                        <input id="application_opening_date" name="application_opening_date" type="date"
                            class="form-control @error('application_opening_date') is-invalid @enderror"
                            value="{{ old('application_opening_date', $scholarship->application_opening_date?->format('Y-m-d')) }}">
                        @error('application_opening_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="application_deadline" class="form-label">Application deadline</label>
                        <input id="application_deadline" name="application_deadline" type="date"
                            class="form-control @error('application_deadline') is-invalid @enderror"
                            value="{{ old('application_deadline', $scholarship->application_deadline?->format('Y-m-d')) }}">
                        @error('application_deadline')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="source_url" class="form-label">Official source URL <span class="text-danger">*</span></label>
                        <input id="source_url" name="source_url" type="url" required maxlength="2048"
                            class="form-control @error('source_url') is-invalid @enderror"
                            value="{{ old('source_url', $scholarship->source_url) }}">
                        @error('source_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="official_application_url" class="form-label">Official application URL</label>
                        <input id="official_application_url" name="official_application_url" type="url" maxlength="2048"
                            class="form-control @error('official_application_url') is-invalid @enderror"
                            value="{{ old('official_application_url', $scholarship->official_application_url) }}">
                        @error('official_application_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="verification_status" class="form-label">Verification status</label>
                        <select id="verification_status" name="verification_status" required class="form-select @error('verification_status') is-invalid @enderror">
                            <option value="unverified" @selected(old('verification_status', $scholarship->verification_status) === 'unverified')>Pending official source review</option>
                            <option value="verified" @selected(old('verification_status', $scholarship->verification_status) === 'verified')>Verified</option>
                        </select>
                        @error('verification_status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-check mt-2">
                            <input id="source_reviewed" name="source_reviewed" type="checkbox" value="1"
                                class="form-check-input @error('source_reviewed') is-invalid @enderror"
                                @checked(old('source_reviewed'))>
                            <label for="source_reviewed" class="form-check-label">I checked this scholarship against its official source.</label>
                            @error('source_reviewed')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="status" class="form-label">Publication status</label>
                        <select id="status" name="status" required class="form-select @error('status') is-invalid @enderror">
                            @foreach([
                                'pending_verification' => 'Unpublished · pending verification',
                                'active' => 'Published · active',
                                'upcoming' => 'Published · upcoming',
                                'archived' => 'Unpublished · archived',
                                'expired' => 'Expired',
                            ] as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $scholarship->status) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <p class="form-text mb-0">Public visibility also requires verified status and a current deadline.</p>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">{{ $isEditing ? 'Update scholarship' : 'Add scholarship' }}</button>
                        <a href="{{ route('admin.scholarships.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </div>
            </form>
        </section>
    </div>
@endsection
