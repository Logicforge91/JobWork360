@extends ('layouts.marketing')
@section ('title', 'Development privacy notice | JobWork360')
@section ('content')
    <section class="page-hero">
        <div class="container">
            <div class="eyebrow">Development notice</div>
            <h1>Privacy and test data.</h1>
            <p>This is not a final legal privacy policy for a commercial service.</p>
        </div>
    </section>
    <section class="section narrow prose container">
        <h2>Public browsing</h2>
        <p>The supplied pages have no third-party analytics or advertising scripts. The Laravel server may use necessary session and security cookies and standard operational logs.</p>
        <h2>Local test enquiries</h2>
        <p>Enquiry submission is disabled by default. If an operator enables local test capture, the test company, email, interest, message and consent time are stored in the local marketing database. No emails are sent. Use fictitious data only.</p>
        <h2>Local authentication testing</h2>
        <p>When explicitly enabled, local pilot registration stores fictitious account and company details, password hashes, email verification status, encrypted authenticator keys, hashed recovery and reset codes, and session records. Test messages are captured in a local mailbox. Do not enter real personal or business information into this development environment.</p>
        <h2>Before a public release</h2>
        <p>The operator must approve a privacy policy, retention and deletion process, access controls, lawful processing basis, security protections and a verified contact channel before collecting real enquiries.</p>
        <a class="button button-outline" href="{{ route('contact') }}"
            >Return to contact</a
        >
    </section>
@endsection
