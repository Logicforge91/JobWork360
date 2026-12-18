@extends('layouts.manufacturer')

@section('title', 'Document versions')
@section('description', 'Every uploaded version remains traceable; approvals require independent review.')

@section('actions')
    <a class="button subtle" href="{{ route('compliance.index', $workspace->slug) }}">Back to register</a>
    @if ($can('audit'))
        <a class="button subtle" href="{{ route('compliance.audit', $workspace->slug) }}">Audit history</a>
    @endif
@endsection

@section('content')
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>{{ $d->title }}</h2>
                <p>Controlled {{ ucfirst($d->category) }} record</p>
            </div>
        </div>

        <dl class="facts compliance-facts">
            <dt>Site</dt>
            <dd>{{ $d->site_name ?: 'Unknown site' }}</dd>
            <dt>Vendor</dt>
            <dd>{{ $d->vendor_name ?: 'Unknown vendor' }}</dd>
        </dl>
    </section>

    @if ($can('upload'))
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Upload a new version</h2>
                    <p>PDF only, up to {{ number_format((int) config('documents.max_kb', 5120)) }} KB. New versions require review.</p>
                </div>
            </div>

            <form method="post" enctype="multipart/form-data" action="{{ route('compliance.upload', [$workspace->slug, $d->id]) }}" class="stack">
                @csrf
                <label>
                    PDF file
                    <input type="file" name="file" accept="application/pdf,.pdf" required>
                </label>
                <label>
                    Expiry date <span class="muted">(optional)</span>
                    <input type="date" name="expires_on" value="{{ old('expires_on') }}">
                </label>
                <button class="button primary" type="submit">Upload version</button>
            </form>
        </section>
    @endif

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Version history</h2>
                <p>{{ $versions->total() }} version{{ $versions->total() === 1 ? '' : 's' }} recorded</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Version</th>
                        <th scope="col">Status</th>
                        <th scope="col">Expiry</th>
                        <th scope="col">Review details</th>
                        @if ($downloadEnabled)
                            <th scope="col">File</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($versions as $version)
                        @php
                            $canDownloadVersion = $downloadEnabled && (($version->status !== 'pending' && $can('download')) || ($version->status === 'pending' && $can('review')));
                            $isExpired = $version->expires_on && $version->expires_on < now()->toDateString();
                        @endphp
                        <tr>
                            <td>v{{ $version->version }}</td>
                            <td>
                                <span class="status" data-status="{{ $version->status }}">{{ ucfirst($version->status) }}</span>
                            </td>
                            <td>
                                @if ($version->expires_on)
                                    <span class="{{ $isExpired ? 'compliance-expired' : '' }}">
                                        {{ $version->expires_on }}{{ $isExpired ? ' (expired)' : '' }}
                                    </span>
                                @else
                                    Not specified
                                @endif
                            </td>
                            <td>
                                <div class="compliance-review-meta">
                                    <span class="muted">Uploaded by {{ $version->creator_name ?: 'Unknown user' }}</span>
                                </div>
                                @if ($version->status === 'pending' && $can('review') && (string) $version->creator_user_id !== (string) auth()->id())
                                    <form method="post" action="{{ route('compliance.review', [$workspace->slug, $d->id, $version->id]) }}" class="stack compliance-review-form">
                                        @csrf
                                        <label>
                                            Decision
                                            <select name="decision" required>
                                                <option value="approved">Approve</option>
                                                <option value="rejected">Reject</option>
                                            </select>
                                        </label>
                                        <label>
                                            Review reason
                                            <textarea name="reason" rows="3" required maxlength="500">{{ old('reason') }}</textarea>
                                        </label>
                                        <label class="checkbox-label">
                                            <input type="checkbox" name="confirm" value="1" required>
                                            Independent review confirmed
                                        </label>
                                        <button class="button" type="submit">Record review</button>
                                    </form>
                                @elseif ($version->status === 'pending')
                                    <span class="muted">Waiting for an independent reviewer.</span>
                                @elseif ($version->review_reason)
                                    {{ $version->review_reason }}
                                @else
                                    <span class="muted">Not reviewed</span>
                                @endif
                            </td>
                            @if ($downloadEnabled)
                                <td>
                                    @if ($canDownloadVersion)
                                        <a class="button subtle" href="{{ route('compliance.download', [$workspace->slug, $d->id, $version->id]) }}">Download PDF</a>
                                    @else
                                        <span class="muted">Restricted</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td class="empty" colspan="{{ $downloadEnabled ? 5 : 4 }}">No versions uploaded.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $versions->links() }}
    </section>
@endsection
