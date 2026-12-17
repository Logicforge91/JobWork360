@extends ('layouts.platform')
@section ('title','Plans')
@section ('heading','Plan catalogue')
@section ('description','Versioned commercial plans. Published prices and limits are immutable; create a new version to change them.')
@section ('actions')
    @if (app(\App\Modules\Tenancy\Application\Services\PlatformAccess::class)->grants(auth()->id())->contains('plan.manage'))
        <a class="button primary" href="{{ route('platform.plans.create') }}"
            >+ New plan version</a
        >
    @endif
@endsection
@section ('content')
    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Code / version</th>
                        <th>Monthly price</th>
                        <th>Availability</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($plans as $plan)
                        <tr>
                            <td><strong>{{ $plan->name }}</strong></td>
                            <td>{{ $plan->code }} · v{{ $plan->version }}</td>
                            <td>
                                {{ $plan->currency }} {{ $plan->monthly_price }}
                            </td>
                            <td>
                                <span
                                    class="status"
                                    data-status="{{ $plan->status }}"
                                    >{{ $plan->status }}</span
                                >
                            </td>
                            <td>
                                <a
                                    href="{{ route('platform.plans.show',$plan->id) }}"
                                    >Details →</a
                                >
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="empty">
                                No plans configured.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('platform.partials.pager',['items'=>$plans])
    </section>
@endsection
