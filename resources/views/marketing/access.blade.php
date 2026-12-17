@extends ('layouts.marketing')
@section ('title','Account access | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Account access</div>
            <h1>Enter your industrial workspace.</h1>
            @if (config('access.enabled'))
                <p>Sign in with verified email and MFA. Only authorised manufacturer workspaces are available in this development release.</p>
                <div class="actions">
                    <a class="button button-primary" href="{{ route('login') }}"
                        >Sign in</a
                    >
                    @if (config('access.registration'))
                        <a
                            class="button button-outline"
                            href="{{ route('register') }}"
                            >Register pilot workspace</a
                        >
                    @endif
                </div>
            @else
                <p>Account access is disabled until the database and mail configuration have been verified.</p>
                <div class="actions">
                    <a class="button button-primary" href="{{ route('demo') }}"
                        >Explore pilot enquiry</a
                    ><a class="button button-outline" href="{{ route('home') }}"
                        >Return home</a
                    >
                </div>
            @endif
        </div>
    </section>
@endsection
