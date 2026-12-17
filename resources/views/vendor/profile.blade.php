@extends ('layouts.vendor')
@section ('title','Vendor profile')
@section ('description','Assigned contact and manufacturer information.')
@section ('content')
    <section class="panel">
        <dl class="vendor-details">
            <dt>Vendor</dt>
            <dd>{{ $workspace->display_name }}</dd>
            <dt>Manufacturer</dt>
            <dd>{{ $workspace->legal_name }}</dd>
            <dt>Contact</dt>
            <dd>{{ $workspace->contact_name }}</dd>
            <dt>Email</dt>
            <dd>{{ $workspace->contact_email }}</dd>
            <dt>Phone</dt>
            <dd>{{ $workspace->phone ?? 'Not provided' }}</dd>
        </dl>
        <p class="muted">Contact your manufacturer to update your profile or access.</p>
    </section>
@endsection
