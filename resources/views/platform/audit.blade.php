@extends ('layouts.platform')
@section ('title','Audit trail')
@section ('heading','Platform audit history')
@section ('description','Append-only administrative change evidence. Only platform audit events and approved metadata keys are displayed.')
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Occurred (UTC)</th>
                        <th>Action</th>
                        <th>Actor / tenant ID</th>
                        <th>Correlation</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $event)
                        <tr>
                            <td>
                                {{ $event->occurred_at->format('Y-m-d H:i:s') }}
                            </td>
                            <td>{{ $event->action_code }}</td>
                            <td>
                                {{ $event->actor_user_id??'Privileged CLI / system' }} / {{ $event->tenant_ref??'—' }}
                            </td>
                            <td class="break">{{ $event->correlation_id }}</td>
                            <td>
                                <details>
                                    <summary>View metadata</summary>
                                    <pre
                                        >{{ json_encode(array_intersect_key($event->metadata_json ?? [],array_flip(['reason','from','to','plan_id','code','version','subscription_id','status','source','target_user_id','role'])),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre
                                    >
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="empty">No audit events.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('platform.partials.pager',['items'=>$events])
    </section>
@endsection
