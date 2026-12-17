@extends ('layouts.marketing')
@section ('title', 'Workflow | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">End-to-end workflow</div>
            <h1>From job order to verified settlement.</h1>
            <p>Follow an illustrative 1,000-component manufacturing job through the proposed platform.</p>
        </div>
    </section>
    <section class="section container">
        <div class="workflow-grid">
            @foreach ($steps as $step)
                <article class="feature-card">
                    <h2>{{ $step['title'] }}</h2>
                    <p>{{ $step['description'] }}</p>
                </article>
            @endforeach
        </div>
    </section>
    <section class="workflow-section section">
        <div class="detail-grid container">
            <div>
                <div class="eyebrow">Interactive example</div>
                <h2>Reconcile a material return.</h2>
                <p>Enter sample component quantities and see the outstanding custody and approved processing value. This is not a live transaction.</p>
                <form
                    class="calculator"
                    id="reconcile-calculator"
                    data-client-form="true"
                >
                    <label for="sent">Dispatched units</label
                    ><input
                        id="sent"
                        type="number"
                        min="0"
                        max="1000000"
                        value="{{ $calculator['sent'] }}"
                        required
                    /><label for="accepted">Accepted units</label
                    ><input
                        id="accepted"
                        type="number"
                        min="0"
                        max="1000000"
                        value="{{ $calculator['accepted'] }}"
                        required
                    /><label for="rejected">Rejected units returned</label
                    ><input
                        id="rejected"
                        type="number"
                        min="0"
                        max="1000000"
                        value="{{ $calculator['rejected'] }}"
                        required
                    /><label for="rate">Processing rate (₹, whole rupees)</label
                    ><input
                        id="rate"
                        type="number"
                        min="0"
                        max="100000"
                        value="{{ $calculator['rate'] }}"
                        required
                    /><button type="submit" class="button button-primary">
                        Calculate
                    </button>
                </form>
            </div>
            <div class="feature-card result-card" aria-live="polite">
                <div class="eyebrow">Calculated result</div>
                <p id="calc-error" class="error" hidden></p>
                <div class="price" id="pending-output">50</div>
                <p>Units outstanding at vendor</p>
                <div class="price" id="value-output">₹22,500</div>
                <p>Illustrative amount payable, assuming accepted units only, before tax.</p>
                <noscript
                    >JavaScript is needed to recalculate the example.</noscript
                >
            </div>
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
