@extends ('layouts.manufacturer')
@section ('title','Job orders')
@section ('description','Plan subcontracting work, track approvals and reserve material against approved revisions.')
@section ('content')
    @php ($can=fn($p)=>\App\Modules\Jobs\Application\JobService::can($grants,$p))
    <div class="job-kpis">
        @foreach ($counts as $state=>$count)
            <a
                class="panel"
                href="{{ route('jobs.index',[$workspace->slug,'status'=>$state]) }}"
                ><span>{{ ucfirst(str_replace('_',' ',$state)) }}</span
                ><strong>{{ $count }}</strong></a
            >
        @endforeach
    </div>
    <section class="panel">
        <div class="vm-nav">
            @if ($can('job-01.createJob'))
                <a
                    class="button"
                    href="{{ route('jobs.create',$workspace->slug) }}"
                    >Create job order</a
                >
            @endif
        </div>
        <form method="get" class="vm-filter">
            <label
                >Job ID<input
                    type="text"
                    name="q"
                    value="{{ request('q') }}"
                    inputmode="numeric" /></label
            ><label
                >Site<select name="site_id">
                    <option value="">All assigned sites</option>
                    @foreach ($choices['sites'] as $s)
                        <option
                            value="{{ $s->id }}"
                            @selected ((string)request('site_id')===(string)$s->id)
                        >
                            {{ $s->code }} · {{ $s->name }}
                        </option>
                    @endforeach</select></label
            ><label
                >Status<select name="status">
                    <option value="">All statuses</option>
                    @foreach (['draft','submitted','approved','rejected','accepted','in_progress','cancelled'] as $state)
                        <option @selected (request('status')===$state)>
                            {{ $state }}
                        </option>
                    @endforeach</select></label
            ><button class="button">Filter</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Site ID</th>
                        <th>Vendor ID</th>
                        <th>Process ID</th>
                        <th>Status</th>
                        <th>Updated UTC</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $job)
                        <tr>
                            <td>
                                @if ($can('job-01.getJob'))
                                    <a
                                        href="{{ route('jobs.show',[$workspace->slug,$job->id]) }}"
                                        >JW-{{ $job->id }}</a
                                    >
                                @else
                                    JW-{{ $job->id }}
                                @endif
                            </td>
                            <td>{{ $job->site_id }}</td>
                            <td>{{ $job->vendor_id }}</td>
                            <td>{{ $job->process_id }}</td>
                            <td>
                                <span
                                    class="job-status"
                                    >{{ str_replace('_',' ',$job->status) }}</span
                                >
                            </td>
                            <td>{{ $job->updated_at }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                No managed jobs match these filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include ('vendormaster.partials.pager')
    </section>
@endsection
