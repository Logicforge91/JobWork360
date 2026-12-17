@extends ('layouts.manufacturer')
@section ('title','Job JW-'.$job->id)
@section ('description','Review planning, commercial snapshots, approval, material reservations and subcontractor updates.')
@section ('content')
    @php ($can=fn($p)=>\App\Modules\Jobs\Application\JobService::can($grants,$p))
    @php ($scope=[$workspace->slug,$job->id])
    @php ($draft=$job->status==='draft'&&(string)$rev->created_by===(string)$workspace->membership_id)
    <a href="{{ route('jobs.index',$workspace->slug) }}">Back to job orders</a>
    <div class="job-kpis">
        <div class="panel">
            <span>Status</span
            ><strong>{{ ucfirst(str_replace('_',' ',$job->status)) }}</strong>
        </div>
        <div class="panel">
            <span>Revision</span><strong>{{ $rev->revision_no }}</strong>
        </div>
        <div class="panel">
            <span>Materials</span><strong>{{ $lines->count() }}</strong>
        </div>
        <div class="panel">
            <span>Due date</span><strong>{{ $rev->due_date }}</strong>
        </div>
    </div>
    <section class="panel">
        <h2>Assignment</h2>
        <p>Site {{ $job->site_id }} · Vendor {{ $job->vendor_id }} · Process {{ $job->process_id }}</p>
        <p>Dispatch {{ $rev->planned_dispatch }} · Due {{ $rev->due_date }} · Version {{ $job->row_version }}</p>
        <p>{{ $rev->notes }}</p>
        @if ($draft&&$can('job-01.updateJob')&&((int)$rev->revision_no===1||$can('job-02.updateJobRevision')))
            <form
                class="job-form"
                action="{{ route('jobs.edit',$scope) }}"
                method="post"
            >
                @include ('jobs.key')
                @include ('jobs.dates')
                <button class="button">Update planning dates</button>
            </form>
        @endif
    </section>
    <section class="panel">
        <h2>Material requirements and rates</h2>
        @include ('jobs.lines')
        @if ($draft&&$can('job-01.updateJob')&&((int)$rev->revision_no===1||$can('job-02.updateJobRevision')))
            <details>
                <summary>Add material</summary>
                <form
                    class="job-form"
                    method="post"
                    action="{{ route('jobs.line',$scope) }}"
                >
                    @include ('jobs.key')
                    <input type="hidden" name="mode" value="add" />
                    @include ('jobs.line-fields')
                    <button class="button">Add line</button>
                </form>
            </details>
            @foreach ($lines as $line)
                <details>
                    <summary>
                        Edit line {{ $line->id }} · {{ $line->description_snapshot }}
                    </summary>
                    <form
                        class="job-form"
                        method="post"
                        action="{{ route('jobs.line',$scope) }}"
                    >
                        @include ('jobs.key')
                        <input type="hidden" name="mode" value="update" /><input
                            type="hidden"
                            name="line_id"
                            value="{{ $line->id }}"
                        />
                        @include ('jobs.line-fields')
                        <button class="button">Update quantity and rate</button>
                    </form>
                    @if ($lines->count()>1)
                        <form
                            method="post"
                            action="{{ route('jobs.line',$scope) }}"
                        >
                            @include ('jobs.key')
                            <input
                                type="hidden"
                                name="mode"
                                value="remove"
                            /><input
                                type="hidden"
                                name="line_id"
                                value="{{ $line->id }}"
                            /><button class="button subtle">
                                Remove draft line
                            </button>
                        </form>
                    @endif
                </details>
            @endforeach
        @endif
    </section>
    <section class="panel">
        <h2>Workflow actions</h2>
        <p class="muted">Approval requires a different maker and checker. Revision and cancellation release all active reservations; no physical material is moved.</p>
        @foreach (['submit'=>['job-01.submitJob',['draft'],'Submit for approval'],'approve'=>['job-01.approveJob',['submitted'],'Approve and publish'],'reject'=>['job-01.rejectJob',['submitted'],'Reject submission'],'revise'=>['job-02.createJobRevision',['approved','rejected'],'Create new revision'],'cancel'=>['job-02.cancelJob',['draft','submitted','rejected','approved','accepted'],'Cancel job']] as $action=>[$perm,$states,$title])
            @if ($can($perm)&&in_array($job->status,$states,true)&&($action!=='submit'||($draft&&((int)$rev->revision_no===1||$can('job-02.submitJobRevision'))))&&(!in_array($action,['approve','reject'],true)||((string)$rev->created_by!==(string)$workspace->membership_id))&&($action!=='approve'||(int)$rev->revision_no===1||$can('job-02.approveJobRevision')))
                <details>
                    <summary>{{ $title }}</summary>
                    <form
                        class="job-form"
                        method="post"
                        action="{{ route('jobs.transition',array_merge($scope,[$action])) }}"
                    >
                        @include ('jobs.key')
                        <label
                            >Reason<input
                                name="reason"
                                required
                                maxlength="500" /></label
                        ><label class="job-check"
                            ><input
                                type="checkbox"
                                name="confirm"
                                value="1"
                                required
                            />
                            Confirm {{ strtolower($title) }}</label
                        ><button class="button">{{ $title }}</button>
                    </form>
                </details>
            @endif
        @endforeach
    </section>
    @if ($can('dsp-01.reserveDispatchStock')||$can('dsp-01.releaseReservation'))
        <section class="panel">
            <h2>Stock reservations</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Reservation</th>
                            <th>Line</th>
                            <th>Balance</th>
                            <th>Quantity</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($reservations as $row)
                            <tr>
                                <td>{{ $row->id }}</td>
                                <td>{{ $row->job_revision_line_id }}</td>
                                <td>{{ $row->balance_id }}</td>
                                <td>{{ $row->quantity }}</td>
                                <td>{{ $row->status }}</td>
                                <td>
                                    @if ($row->status==='active'&&$can('dsp-01.releaseReservation'))
                                        <form
                                            method="post"
                                            action="{{ route('jobs.release',$scope) }}"
                                        >
                                            @include ('jobs.key')
                                            <input
                                                type="hidden"
                                                name="reservation_id"
                                                value="{{ $row->id }}"
                                            /><label
                                                >Release reason<input
                                                    name="reason"
                                                    required
                                                    maxlength="500" /></label
                                            ><button class="button subtle">
                                                Release
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    No reservations for this revision.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($can('dsp-01.reserveDispatchStock')&&in_array($job->status,['approved','accepted'],true))
                <form
                    class="job-form"
                    method="post"
                    action="{{ route('jobs.reserve',$scope) }}"
                >
                    @include ('jobs.key')
                    <div class="job-fields">
                        <label
                            >Revision line<select name="line_id" required>
                                @foreach ($lines as $row)
                                    <option value="{{ $row->id }}">
                                        {{ $row->id }} · {{ $row->description_snapshot }}
                                    </option>
                                @endforeach</select></label
                        ><label
                            >Warehouse stock balance<select
                                name="balance_id"
                                required
                            >
                                <option value="">
                                    Select matching material lot
                                </option>
                                @foreach ($balances as $b)
                                    <option value="{{ $b->id }}">
                                        Balance {{ $b->id }} · lot {{ $b->batch_id }} ·
                                        location {{ $b->location_id }} ·
                                        Available {{ bcsub((string)$b->quantity,(string)$b->reserved_qty,6) }}
                                    </option>
                                @endforeach</select></label
                        ><label
                            >Quantity (base)<input
                                name="quantity"
                                required
                                inputmode="decimal"
                        /></label>
                    </div>
                    <label class="job-check"
                        ><input
                            type="checkbox"
                            name="confirm"
                            value="1"
                            required
                        />
                        Reserve without physical dispatch</label
                    ><button class="button">Reserve stock</button>
                </form>
            @endif
        </section>
    @endif
    @if ($can('job-03.listVendorDecisions')||$can('job-03.reviewVendorDecision'))
        <section class="panel">
            <h2>Vendor decisions</h2>
            @forelse ($decisions as $d)
                <div class="job-event">
                    <strong
                        >{{ $d->decision }} · {{ $d->review_status }}</strong
                    >
                    <p>
                        {{ $d->reason }}
                        @if ($d->proposed_due_date) Proposed:{{ $d->proposed_due_date }} @endif
                    </p>
                    @if ($can('job-03.reviewVendorDecision')&&$d->review_status==='pending'&&$job->status==='approved')
                        <form
                            class="job-form"
                            method="post"
                            action="{{ route('jobs.review',$scope) }}"
                        >
                            @include ('jobs.key')
                            <input
                                type="hidden"
                                name="decision_id"
                                value="{{ $d->id }}"
                            /><label
                                >Review reason<input
                                    name="reason"
                                    required
                                    maxlength="500" /></label
                            ><label class="job-check"
                                ><input
                                    type="checkbox"
                                    name="confirm"
                                    value="1"
                                    required
                                />
                                Record review (acceptance advances status;
                                proposals require a new revision)</label
                            ><button class="button">Review decision</button>
                        </form>
                    @endif
                </div>
            @empty
                <p>No decisions on current revision.</p>
            @endforelse
        </section>
    @endif
    @if ($can('job-04.listJobProgress'))
        <section class="panel">
            <h2>Production progress</h2>
            @forelse ($progress as $event)
                <div class="job-event">
                    <strong
                        >{{ $event->stage }} · {{ $event->event_at }}</strong
                    >
                    <p>{{ $event->note }} · Estimated completion {{ $event->estimated_completion??'—' }}</p>
                </div>
            @empty
                <p>No production reports.</p>
            @endforelse
        </section>
    @endif
    @if ($can('job-02.listJobRevisions'))
        <section class="panel">
            <h2>Revision history</h2>
            <ul>
                @foreach ($revisions as $history)
                    <li>
                        @if ($can('job-02.getJobRevision'))
                            <a
                                href="{{ route('jobs.revision',array_merge($scope,[$history->id])) }}"
                                >Revision {{ $history->revision_no }}</a
                            >
                        @else
                            Revision {{ $history->revision_no }}
                        @endif
                        · {{ $history->status }} · {{ $history->created_at }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($can('job-01.getJobTimeline'))
        <section class="panel">
            <h2>Activity timeline</h2>
            @forelse ($timeline as $event)
                <div class="job-event">
                    <strong
                        >{{ $event->action_code }} · {{ $event->occurred_at }}</strong
                    >
                    <p>{{ $event->reason }}</p>
                </div>
            @empty
                <p>No actions recorded.</p>
            @endforelse
        </section>
    @endif
@endsection
