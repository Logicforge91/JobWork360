@extends ('layouts.marketing')
@section ('title', ($kind === 'demo' ? 'Request demo' : 'Contact').' | JobWork360')
@section ('content')
    <section class="page-hero enquiry-hero">
        <div class="container">
            <div class="eyebrow"><span class="status-dot"></span> Pilot discovery</div>
            <h1>
                {{ $kind === 'demo' ? 'Request a demo.' : 'Start a conversation.' }}
            </h1>
            <p>Tell us how work moves through your plant and partner network. We’ll use your notes to shape the right conversation.</p>
        </div>
    </section>
    <section class="section detail-grid container enquiry-layout">
        <aside>
            <div class="eyebrow">{{ $kind === 'demo' ? 'What the session covers' : 'Start with context' }}</div>
            <h2>{{ $kind === 'demo' ? 'A focused conversation about your operation.' : 'The more context, the better.' }}</h2>
            <p>Share a few details and we can keep the discussion grounded in your actual job-work flow.</p>
            <ul class="check-list">
                <li>Current job-work and vendor processes</li>
                <li>Material tracking and quality challenges</li>
                <li>Pilot workflow and proposed requirements</li>
            </ul>
                <p class="notice">Enquiry collection is not enabled for this deployment.</p>
            <div class="enquiry-steps"><div><strong>01</strong><span>Send your context</span></div><div><strong>02</strong><span>Review the workflow</span></div><div><strong>03</strong><span>Decide on next steps</span></div></div>
            <p class="fine-print">Your information is used for this development preview only.</p>
            <a class="text-link" href="{{ route('privacy') }}"
                >Read development privacy notice →</a
            >
        </aside>
        <div class="feature-card enquiry-card">
            <div class="form-kicker">{{ $kind === 'demo' ? 'DEMO REQUEST' : 'GENERAL ENQUIRY' }}</div>
            <h2>{{ $kind === 'demo' ? 'Book a discovery session' : 'Send an enquiry' }}</h2>
            <p class="form-intro">Fields marked with * are required.</p>
            @if (session('enquiry_saved'))
                <p role="status" class="notice">{{ session('enquiry_saved') }}</p>
            @endif
            @if (!$enabled)
                <p class="notice">Submission disabled. This is a form preview.</p>
            @endif
            @if ($errors->any())
                <div role="alert" class="error">
                    <p>Please correct the following:</p>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <form
                method="post"
                action="{{ route($kind.'.store') }}"
                class="enquiry-form"
            >
                @csrf
                <label for="company">Company name *</label
                ><input
                    id="company"
                    name="company"
                    maxlength="120"
                    value="{{ old('company') }}"
                    required
                    placeholder="Example Engineering"
                />
                    <label for="email">Business email *</label
                ><input
                    id="email"
                    name="email"
                    type="email"
                    maxlength="254"
                    value="{{ old('email') }}"
                    required
                        placeholder="name@company.in"
                />
                <label for="interest">Plan interest</label
                ><select id="interest" name="interest">
                    <option value="general" @selected (old('interest', $interest) === 'general')>
                        General enquiry
                    </option>
                    @foreach ($plans as $value => $plan)
                        <option
                            value="{{ $value }}"
                            @selected (old('interest', $interest) === $value)
                        >
                            {{ $plan['name'] }}
                        </option>
                    @endforeach
                </select>
                <label for="message">Workflow notes (optional)</label
                ><textarea
                    id="message"
                    name="message"
                    maxlength="1000"
                    rows="4"
                    placeholder="Describe a fictional job-work scenario"
                    >{{ old('message') }}</textarea
                >
                <div class="honeypot" aria-hidden="true">
                    <label for="website">Leave blank</label
                    ><input
                        id="website"
                        name="website"
                        tabindex="-1"
                        autocomplete="off"
                    />
                </div>
                <label class="consent"
                    ><input
                        type="checkbox"
                        name="consent"
                        value="1"
                        required
                        @checked (old('consent'))
                    /><span
                        >I understand this is a local test and will only use
                        fictitious data.</span
                    ></label
                >
                <button
                    class="button button-primary"
                    type="submit"
                    @disabled (!$enabled)
                >
                        {{ $kind === 'demo' ? 'Request demo' : 'Send enquiry' }} <span aria-hidden="true">&rarr;</span>
                </button>
            </form>
        </div>
    </section>
@endsection
