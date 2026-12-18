@extends('layouts.manufacturer')

@section('title', 'Compliance audit')
@section('description', 'Tenant-scoped document activity history.')

@section('actions')
    <a class="button subtle" href="{{ route('compliance.index', $workspace->slug) }}">Back to register</a>
@endsection

@section('content')
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Document audit history</h2>
                <p>All entries are restricted to sites available in this workspace.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Time</th>
                        <th scope="col">Action</th>
                        <th scope="col">Document</th>
                        <th scope="col">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td><time datetime="{{ $item->occurred_at }}">{{ $item->occurred_at }}</time></td>
                            <td>{{ ucwords(str_replace(['compliance.', '_', '-'], ['', ' ', ' '], $item->action_code)) }}</td>
                            <td>
                                @if ($item->document_title)
                                    <a href="{{ route('compliance.show', [$workspace->slug, $item->resource_id]) }}">{{ $item->document_title }}</a>
                                @else
                                    Document #{{ $item->resource_id }}
                                @endif
                            </td>
                            <td>{{ $item->reason ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="empty" colspan="4">No compliance activity recorded.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $items->links() }}
    </section>
@endsection
