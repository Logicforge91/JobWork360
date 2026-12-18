<div class="page-intro">
    <div>
        <p class="eyebrow">{{ $eyebrow ?? '' }}</p>
        <h1>@yield('title')</h1>
        <p class="muted">
            @if (isset($description))
                {{ $description }}
            @else
                @yield('description')
            @endif
        </p>
    </div>
    <div class="page-actions">
        @yield('actions')
    </div>
</div>

@if (session('status'))
    <div class="notice success" role="status">{{ session('status') }}</div>
@endif

    @if ($errors->any())
        <div class="notice error" role="alert">
            <strong>Review your input</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
