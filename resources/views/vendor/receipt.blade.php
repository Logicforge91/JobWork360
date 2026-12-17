@extends ('layouts.vendor')
@section ('title','Material receipt report')
@section ('description','Submit the actual observed quantity. This is not a stock acknowledgement posting.')
@section ('content')
    <section class="panel">
        <h2>Allocation #{{ $item->id }}</h2>
        <p>Dispatch #{{ $item->dispatch_id }} · Job #{{ $item->job_id }}</p>
        <p>{{ $item->description_snapshot }} · Lot {{ $item->lot_no }}</p>
        <div class="metric-grid">
            <article class="metric">
                <span>Expected quantity</span
                ><strong>{{ $item->quantity }}</strong
                ><small>{{ $item->unit }}</small>
            </article>
        </div>
        @if ($item->report_status)
            <div class="notice">
                Reported {{ $item->reported_qty }} {{ $item->unit }} · {{ $item->report_status }}.
                Contact the manufacturer for corrections.
            </div>
        @else
            <form
                class="vendor-form"
                method="post"
                action="{{ route('vendor.report',[...$scope,$item->id]) }}"
            >
                @csrf
                <label for="quantity">Actual quantity ({{ $item->unit }})</label
                ><input
                    name="quantity"
                    id="quantity"
                    inputmode="decimal"
                    value="{{ old('quantity',$item->quantity) }}"
                    maxlength="21"
                    required
                /><label for="reason"
                    >Reason for difference (required if actual differs)</label
                ><textarea
                    name="reason"
                    id="reason"
                    maxlength="500"
                    >{{ old('reason') }}</textarea
                >
                <p class="muted">One report per allocation. Confirm the quantity before submitting. Stock balances are not changed.</p>
                <button class="button" type="submit">
                    Submit receipt report
                </button>
            </form>
        @endif
        <a href="{{ route('vendor.dispatches',$scope) }}"
            >Back to incoming materials</a
        >
    </section>
@endsection
