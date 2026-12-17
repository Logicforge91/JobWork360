@extends ('layouts.marketing')
@section ('title', ($kind === 'demo' ? 'Request demo' : 'Contact').' | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Pilot discovery</div>
            <h1>
                {{ $kind === 'demo' ? 'Request a demo.' : 'Start a conversation.' }}
            </h1>
            <p>Explore how job-work coordination could fit your manufacturing workflow. This preview does not send messages or book demos.</p>
        </div>
    </section>
    <section class="section detail-grid container">
        <aside>
            <h2>What to discuss</h2>
            <ul class="check-list">
                <li>Current job-work and vendor processes</li>
                <li>Material tracking and quality challenges</li>
                <li>Pilot workflow and proposed requirements</li>
            </ul>
            <p class="notice">Use fictitious sample data only. Real enquiry collection is not enabled for a public service.</p>
            <a class="text-link" href="{{ route('privacy') }}"
                >Read development privacy notice →</a
            >
        </aside>
        <div class="feature-card enquiry-card">
            <h2>{{ $kind === 'demo' ? 'Demo enquiry' : 'Contact enquiry' }}</h2>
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
                <label for="email">Sample email *</label
                ><input
                    id="email"
                    name="email"
                    type="email"
                    maxlength="254"
                    value="{{ old('email') }}"
                    required
                    placeholder="test@example.com"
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
                    Submit test enquiry
                </button>
            </form>
        </div>
    </section>
@endsection
