@extends ('layouts.vendor')
@section ('title','Job details')
@section ('description','Approved revision and shared material lines.')
@section ('content')
    <section class="panel">
        <p>Job #{{ $job->id }} · {{ $job->status }}</p>
        <p>Revision {{ $rev->revision_no }} · Due {{ $rev->due_date ?? 'Not specified' }}</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Quantity</th>
                        <th>Unit</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lines as $line)
                        <tr>
                            <td>{{ $line->description_snapshot }}</td>
                            <td>{{ $line->quantity }}</td>
                            <td>{{ $line->unit }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3">No lines available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <a href="{{ route('vendor.jobs',$scope) }}">Back to jobs</a>
    </section>
    @if ($managed)
        <section class="panel">
            <h2>Order response</h2>
            @forelse ($decisions as $decision)
                <p>
                    {{ $decision->decision }} · {{ $decision->review_status }}
                    @if ($decision->proposed_due_date) · Proposed{{ $decision->proposed_due_date }} @endif
                </p>
            @empty
                @if ($job->status==='approved')
                    <form
                        method="post"
                        class="job-form"
                        action="{{ route('vendor.jobs.decision',array_merge($scope,[$job->id])) }}"
                    >
                        @csrf
                        <input
                            type="hidden"
                            name="request_key"
                            value="{{ (string)\Illuminate\Support\Str::uuid() }}"
                        /><input
                            type="hidden"
                            name="revision_id"
                            value="{{ $rev->id }}"
                        /><label
                            >Decision<select name="decision">
                                <option value="accept">
                                    Accept assignment
                                </option>
                                <option value="reject">
                                    Decline assignment
                                </option>
                                <option value="propose_date">
                                    Propose a new due date
                                </option>
                            </select></label
                        ><label
                            >Proposed due date (only for date proposals)<input
                                type="date"
                                name="proposed_due_date" /></label
                        ><label
                            >Reason (required for decline or proposal)<textarea
                                name="reason"
                                maxlength="500"
                            ></textarea></label
                        ><button class="button">Submit response</button>
                    </form>
                @endif
            @endforelse
        </section>
        <section class="panel">
            <h2>Production updates</h2>
            <p>Reports are informational and do not transfer or issue inventory.</p>
            @if (in_array($job->status,['accepted','in_progress'],true))
                <form
                    method="post"
                    class="job-form"
                    action="{{ route('vendor.jobs.progress',array_merge($scope,[$job->id])) }}"
                >
                    @csrf
                    <input
                        type="hidden"
                        name="request_key"
                        value="{{ (string)\Illuminate\Support\Str::uuid() }}"
                    /><input
                        type="hidden"
                        name="revision_id"
                        value="{{ $rev->id }}"
                    /><label
                        >Stage<select name="stage">
                            @foreach (['started','processing','ready_for_return','delayed'] as $stage)
                                <option>{{ $stage }}</option>
                            @endforeach</select></label
                    ><label
                        >Estimated completion<input
                            name="estimated_completion"
                            type="date" /></label
                    ><label
                        >Note<textarea
                            name="note"
                            required
                            maxlength="500"
                        ></textarea></label
                    ><button class="button">Record update</button>
                </form>
            @endif
            @forelse ($progress as $event)
                <div class="job-event">
                    <strong
                        >{{ $event->stage }} · {{ $event->event_at }}</strong
                    >
                    <p>{{ $event->note }} · ETA {{ $event->estimated_completion??'—' }}</p>
                </div>
            @empty
                <p>No updates reported.</p>
            @endforelse
        </section>
    @endif
@endsection
