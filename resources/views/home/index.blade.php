@extends ('layouts.marketing')
@section ('title', 'JobWork360 | Connect every stage of industrial job work')
@section ('content')
    <section class="hero">
        <div class="hero-grid container">
            <div class="hero-copy">
                <div class="eyebrow">
                    <span class="status-dot"></span> Industrial subcontractor
                    management
                </div>
                <h1>
                    Every job.<br />Every material.<br /><span
                        >One clear view.</span
                    >
                </h1>
                <p class="hero-description">Connect manufacturers and subcontractors from job order to material reconciliation. A focused platform designed for India's manufacturing MSMEs.</p>
                <div class="actions">
                    <a
                        class="button button-primary"
                        href="{{ route('workflow') }}"
                        >Explore the workflow
                        <span aria-hidden="true">→</span></a
                    ><a
                        class="button button-outline"
                        href="{{ route('features') }}"
                        >Discover features</a
                    >
                </div>
                <p class="fine-print">Product in development · Planned features shown below</p>
            </div>
            <div
                class="hero-visual"
                aria-label="Workspace activity preview"
            >
                <div class="preview-header">
                    <span
                        ><span class="mini-mark">JW</span> Material control
                        centre</span
                    ><span class="preview-label">{{ $activity['job'] ? 'Live workspace data' : 'No live data' }}</span>
                </div>
                <div class="preview-body">
                    <div class="preview-title">
                        <div>
                            <p class="micro-label">JOB ORDER · {{ $activity['job']?->id ? 'JO-'.$activity['job']->id : '—' }}</p>
                            <h2>Material overview</h2>
                        </div>
                        <span class="status-pill">{{ $activity['job']?->status ? str_replace('_', ' ', ucfirst($activity['job']->status)) : 'No records' }}</span>
                    </div>
                    <div class="metric-grid">
                        <div>
                            <span>Dispatched</span><strong>{{ $activity['dispatched'] !== null ? number_format($activity['dispatched']) : '—' }}</strong
                            ><small>database total</small>
                        </div>
                        <div>
                            <span>Received</span><strong>{{ $activity['accepted'] !== null ? number_format($activity['accepted']) : '—' }}</strong
                            ><small>database total</small>
                        </div>
                        <div>
                            <span>Rejected</span><strong>{{ $activity['rejected'] !== null ? number_format($activity['rejected']) : '—' }}</strong
                            ><small>database total</small>
                        </div>
                        <div>
                            <span>At vendor</span><strong>{{ $activity['vendor'] !== null ? number_format($activity['vendor']) : '—' }}</strong
                            ><small>database total</small>
                        </div>
                    </div>
                    <div class="chart-panel">
                        <div class="chart-heading">
                            <strong>Material reconciliation</strong
                            ><span>No live data</span>
                        </div>
                        <div
                            class="progress-bar"
                            role="img"
                            aria-label="No live workspace data connected"
                        >
                            <span></span><span></span><span></span>
                        </div>
                        <div class="legend">
                            <span><i></i> Accepted</span
                            ><span><i></i> Rejected</span
                            ><span><i></i> Pending</span>
                        </div>
                    </div>
                    <div class="preview-event">
                        <span class="event-icon" aria-hidden="true">✓</span>
                        <div>
                            <strong>No live transactions yet</strong
                            ><small
                                >Connect a workspace to view material events</small
                            >
                        </div>
                    </div>
                </div>
                <div class="preview-footer">
                    No live workspace connected
                </div>
            </div>
        </div>
    </section>
    <div class="value-strip">
        <div class="strip-inner container">
            <span>Built around the job-work lifecycle</span
            ><span>Manufacturer ↔ Subcontractor</span
            ><span>Designed for regional MSMEs</span>
        </div>
    </div>
    <section id="features" class="section container">
        <div class="section-heading">
            <div class="eyebrow">01 / Product capabilities</div>
            <h2>Control the work outside your factory.</h2>
            <p>Six connected capabilities planned for the core job-work workflow.</p>
        </div>
        <div class="feature-grid">
            @foreach ($features as $slug => $feature)
                <article class="feature-card">
                    <span
                        class="feature-icon"
                        aria-hidden="true"
                        >{{ $feature['icon'] }}</span
                    >
                    <h3>{{ $feature['title'] }}</h3>
                    <p>{{ $feature['description'] }}</p>
                    <a
                        class="text-link card-link"
                        href="{{ route('features.show', $slug) }}"
                        >Explore feature →</a
                    >
                </article>
            @endforeach
        </div>
    </section>
    <section id="workflow" class="section workflow-section">
        <div class="container">
            <div class="section-heading">
                <div class="eyebrow">02 / How it works</div>
                <h2>From raw material to verified return.</h2>
                <p>A shared workflow designed to replace disconnected spreadsheets and manual follow-ups.</p>
            </div>
            <ol class="workflow-grid">
                @foreach ($steps as $step)
                    <li>
                        <h3>{{ $step['title'] }}</h3>
                        <p>{{ $step['description'] }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>
    <section id="benefits" class="section">
        <div class="container industry-grid">
            <div class="section-heading">
                <div class="eyebrow">03 / Business benefits</div>
                <h2>Less chasing. More control.</h2>
                <p>Give your operations team a calmer way to manage the work that happens outside the four walls of the plant.</p>
            </div>
            <div class="benefits-grid">
                <article class="benefit-card"><span class="feature-icon">01</span><h3>See the whole picture</h3><p>Keep every job, vendor, quantity and exception visible from one shared workspace.</p></article>
                <article class="benefit-card"><span class="feature-icon">02</span><h3>Act before delays grow</h3><p>Surface pending inspections, shortages and overdue actions while there is still time to respond.</p></article>
                <article class="benefit-card"><span class="feature-icon">03</span><h3>Close with confidence</h3><p>Finish each job with traceable documents, reconciled quantities and evidence ready for review.</p></article>
            </div>
        </div>
    </section>
    <section id="industries" class="section industry-grid container">
        <div class="section-heading">
            <div class="eyebrow">03 / Who it is for</div>
            <h2>Made for manufacturers who outsource production.</h2>
            <p>Starting with precision machining and industrial components, with a path to other manufacturing segments.</p>
        </div>
        <div class="industry-list">
            @foreach ($industries as $slug => $industry)
                <div>
                    <span aria-hidden="true">↗</span
                    ><a
                        href="{{ route('industries.show', $slug) }}"
                        >{{ $industry['title'] }}</a
                    >
                </div>
            @endforeach
        </div>
    </section>
    <section id="faq" class="section faq-section">
        <div class="faq-grid container">
            <div class="section-heading">
                <div class="eyebrow">04 / Questions</div>
                <h2>Frequently asked questions.</h2>
                <p>Understand the product direction and current development status.</p>
            </div>
            <div class="faq-list">
                @foreach ($faqs as $faq)
                    <details>
                        <summary>{{ $faq['question'] }}</summary>
                        <p>{{ $faq['answer'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>
    <section class="section container">
        <div class="section-heading">
            <div class="eyebrow">05 / Pricing concept</div>
            <h2>Start small. Scale with your operations.</h2>
            <p>Proposed pricing for customer validation. Subscriptions are not available yet.</p>
        </div>
        <div class="feature-grid">
            @foreach ($plans as $slug => $plan)
                <article class="feature-card plan-card">
                    <h3>{{ $plan['name'] }}</h3>
                    <p>{{ $plan['summary'] }}</p>
                    <div class="price">
                        {{ $plan['currency'] }} {{ $plan['price'] }}<small>/month</small>
                    </div>
                    <a
                        class="button button-outline"
                        href="{{ route('pricing') }}"
                        >Compare plans</a
                    >
                </article>
            @endforeach
        </div>
    </section>
    @include ('partials.marketing-cta')
@endsection
