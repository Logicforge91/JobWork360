@extends('layouts.manufacturer')

@section('title', 'Compliance documents')
@section('description', 'Manage controlled supplier compliance documents and review history.')

@section('actions')
    @if ($can('audit'))
        <a class="button subtle" href="{{ route('compliance.audit', $workspace->slug) }}">View audit history</a>
    @endif
@endsection

@section('content')
    @if ($can('upload'))
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h2>New document register</h2>
                    <p>Create the controlled record before uploading its first version.</p>
                </div>
            </div>

            <form method="post" action="{{ route('compliance.create', $workspace->slug) }}" class="form-grid">
                @csrf

                <label>
                    Title
                    <input name="title" required maxlength="160" value="{{ old('title') }}">
                </label>

                <label>
                    Category
                    <select name="category" required>
                        @foreach (['certificate', 'agreement', 'challan', 'other'] as $category)
                            <option value="{{ $category }}" @selected(old('category') === $category)>{{ ucfirst($category) }}</option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Site
                    <select name="site_id" required>
                        <option value="">Select a site</option>
                        @foreach ($sites as $site)
                            <option value="{{ $site->id }}" @selected((string) old('site_id') === (string) $site->id)>{{ $site->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Vendor
                    <select name="vendor_id" required>
                        <option value="">Select a vendor</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}" @selected((string) old('vendor_id') === (string) $vendor->id)>{{ $vendor->display_name }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="compliance-form-actions">
                    <button class="button primary" type="submit">Create register entry</button>
                </div>
            </form>
        </section>
    @endif

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Document register</h2>
                <p>{{ $items->total() }} registered document{{ $items->total() === 1 ? '' : 's' }}</p>
            </div>
        </div>

        <form method="get" action="{{ route('compliance.index', $workspace->slug) }}" class="filters compliance-filters">
            <label>
                Expiry status
                <select name="expiry">
                    <option value="">All documents</option>
                    <option value="expired" @selected(($filters['expiry'] ?? null) === 'expired')>Expired</option>
                    <option value="soon" @selected(($filters['expiry'] ?? null) === 'soon')>Expires within 30 days</option>
                </select>
            </label>
            <button class="button primary" type="submit">Apply filter</button>
            @if (! empty($filters['expiry']))
                <a class="button subtle" href="{{ route('compliance.index', $workspace->slug) }}">Clear</a>
            @endif
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Title</th>
                        <th scope="col">Category</th>
                        <th scope="col">Site</th>
                        <th scope="col">Vendor</th>
                        <th scope="col"><span class="visually-hidden">Action</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $document)
                        <tr>
                            <td>
                                <a href="{{ route('compliance.show', [$workspace->slug, $document->id]) }}">{{ $document->title }}</a>
                            </td>
                            <td>{{ ucfirst($document->category) }}</td>
                            <td>{{ $document->site_name ?: 'Unknown site' }}</td>
                            <td>{{ $document->vendor_name ?: 'Unknown vendor' }}</td>
                            <td class="table-action">
                                <a href="{{ route('compliance.show', [$workspace->slug, $document->id]) }}">View versions</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="empty" colspan="5">No compliance documents match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $items->links() }}
    </section>
@endsection
