<div class="job-fields">
    <label
        >Planned dispatch<input
            type="date"
            name="planned_dispatch"
            value="{{ old('planned_dispatch',$rev->planned_dispatch??now()->toDateString()) }}"
            required /></label
    ><label
        >Due date<input
            type="date"
            name="due_date"
            value="{{ old('due_date',$rev->due_date??now()->addDays(7)->toDateString()) }}"
            required
    /></label>
</div>
<label
    >Internal notes<textarea
        name="notes"
        maxlength="2000"
        >{{ old('notes',$rev->notes??'') }}</textarea
    >
</label>
