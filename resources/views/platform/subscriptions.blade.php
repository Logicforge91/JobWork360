@extends ('layouts.platform')
@section ('title','Subscriptions')
@section ('heading','Subscription register')
@section ('description','Review assignment dates, recorded state and plan versions. Manage subscriptions from the tenant detail page.')
@section ('content')
    <section class="panel">
        @include ('platform.partials.subscription-table')
    </section>
@endsection
