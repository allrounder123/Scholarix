@extends('layouts.admin')

@section('title', 'Manage scholarships')

@section('content')
    <div class="container py-4 py-lg-5">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <p class="sh-eyebrow mb-2">Scholarix administration</p>
                <h1 class="h2 mb-1">Manage scholarships</h1>
                <p class="text-muted mb-0">Review every record, its source, publication status, and verification state.</p>
            </div>
            <a href="{{ route('admin.scholarships.create') }}" class="btn btn-primary">Add scholarship</a>
        </header>

        @if(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        <section class="sh-panel p-3 p-lg-4" aria-label="Scholarship records">
            @if($scholarships->isEmpty())
                <p class="text-muted mb-0">No scholarship records found.</p>
            @else
                <div class="table-responsive">
                    <table class="table sh-table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Scholarship</th>
                                <th scope="col">Origin</th>
                                <th scope="col">Verification</th>
                                <th scope="col">Publication</th>
                                <th scope="col">Deadline</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($scholarships as $scholarship)
                                <tr>
                                    <td>
                                        <span class="fw-semibold d-block">{{ $scholarship->title }}</span>
                                        <span class="small text-muted">{{ $scholarship->organization }}{{ $scholarship->country ? ' · '.$scholarship->country : '' }}</span>
                                        <a class="d-block small" href="{{ $scholarship->source_url }}" target="_blank" rel="noopener noreferrer">Official source</a>
                                    </td>
                                    <td>
                                        @if($scholarship->external_id_source === 'manual_admin')
                                            Manually added
                                        @elseif(filled($scholarship->external_id_source))
                                            AI-discovered
                                        @else
                                            Existing · origin not recorded
                                        @endif
                                    </td>
                                    <td>{{ $scholarship->verification_status === 'verified' ? 'Verified' : 'Pending source review' }}</td>
                                    <td>{{ ucfirst(str_replace('_', ' ', $scholarship->status)) }}</td>
                                    <td class="text-nowrap">{{ $scholarship->application_deadline?->format('M j, Y') ?? 'Not stated' }}</td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-2">
                                            <a href="{{ route('admin.scholarships.edit', $scholarship) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                                            <form method="POST" action="{{ route('admin.scholarships.destroy', $scholarship) }}"
                                                onsubmit="return confirm('Delete this scholarship? This cannot be undone.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $scholarships->links() }}</div>
            @endif
        </section>
    </div>
@endsection
