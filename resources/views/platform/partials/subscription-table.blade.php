<div class="table-wrap">
    <table>
        <thead>
            <tr>
                @unless (isset($tenant))
                    <th>Tenant</th>
                @endunless
                <th>Plan version</th>
                <th>Dates (UTC)</th>
                <th>Recorded / effective state</th>
                <th>External ref</th>
                @if (isset($tenant) && $grants->contains('subscription.manage'))
                    <th>Action</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($subscriptions as $sub)
                <tr>
                    @unless (isset($tenant))
                        <td>
                            <a
                                href="{{ route('platform.tenants.show',$sub->tenant_id) }}"
                                >{{ $sub->tenant_name }}</a
                            >
                        </td>
                    @endunless
                    <td>{{ $sub->plan_name }} · v{{ $sub->plan_version }}</td>
                    <td>
                        {{ $sub->start_at->format('Y-m-d H:i') }}<br />to {{ $sub->end_at->format('Y-m-d H:i') }}
                    </td>
                    <td>
                        <span
                            class="status"
                            data-status="{{ $sub->status }}"
                            >{{ $sub->status }}</span
                        ><small
                            class="muted block"
                            >{{ $sub->end_at->isPast() ? 'Ended' : ($sub->start_at->isFuture() ? 'Scheduled' : 'Within date range') }}</small
                        >
                    </td>
                    <td>{{ $sub->external_ref ?? '—' }}</td>
                    @if (isset($tenant) && $grants->contains('subscription.manage'))
                        <td>
                            @if (in_array($sub->status,['active','trial'],true)&&$sub->end_at->isFuture())
                                <details>
                                    <summary>Suspend</summary>
                                    <form
                                        method="post"
                                        action="{{ route('platform.subscriptions.suspend',['id'=>$tenant->id,'subscription'=>$sub->id]) }}"
                                        class="stack compact"
                                        data-confirm="Suspend this subscription assignment?"
                                    >
                                        @csrf
                                        @include ('platform.partials.reason')
                                        <button
                                            class="button danger"
                                            type="submit"
                                        >
                                            Confirm suspension
                                        </button>
                                    </form>
                                </details>
                            @else
                                —
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="empty">
                        No subscription assignments.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@include ('platform.partials.pager',['items'=>$subscriptions])
