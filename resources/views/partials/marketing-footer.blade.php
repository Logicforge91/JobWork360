<footer class="site-footer">
    <div class="footer-grid container">
        <div>
            <a class="brand" href="{{ route('home') }}"
                ><img
                    src="/logo.svg"
                    alt="JobWork360"
                    aria-hidden="true"
                    style="height: 38px; width: auto; display: block"
            /></a>
            <p>Industrial job-work, connected.</p>
            <p>Designed for manufacturers and their subcontractors.</p>
        </div>
        <div>
            <h3>Product</h3>
            <a href="{{ route('features') }}">Features</a
            ><a href="{{ route('workflow') }}">Workflow</a
            ><a href="{{ route('industries') }}">Industries</a
            ><a href="{{ route('pricing') }}">Pricing</a>
        </div>
        <div>
            <h3>Company</h3>
            <a href="{{ route('about') }}">About</a
            ><a href="{{ route('faq') }}">FAQ</a
            ><a href="{{ route('contact') }}">Contact</a
            ><a href="{{ route('privacy') }}">Privacy notice</a>
        </div>
        <div>
            <h3>Get started</h3>
            <a href="{{ route('demo') }}">Request demo</a
            ><a href="{{ route('access') }}">Account access</a>
            <p>Development preview. Not a live SaaS service.</p>
        </div>
    </div>
    <div class="footer-bottom container">
        <span>© {{ date('Y') }} JobWork360</span
        ><span>Operational data appears after a verified workspace is connected.</span>
    </div>
</footer>
