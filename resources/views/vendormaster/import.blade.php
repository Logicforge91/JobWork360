@extends ('layouts.manufacturer')
@section ('title','Import vendor master')
@section ('content')
    <section class="panel">
        <h2>Create-only CSV import</h2>
        <p>Download the exact header template. Use UTF-8 CSV, maximum 200 vendors and 512 KB. Every row is validated; duplicate codes abort the entire batch. Existing vendors are never overwritten. Export CSV is a reporting format, not an import template.</p>
        <p><a href="{{ route('vendormaster.template',$workspace->slug) }}">Download CSV template</a></p>
        <form
            class="vm-form"
            method="post"
            enctype="multipart/form-data"
            action="{{ route('vendormaster.import.store',$workspace->slug) }}"
        >
            @include ('vendormaster.partials.key')
            <label
                >CSV file<input
                    type="file"
                    required
                    name="file"
                    accept=".csv,text/csv" /></label
            ><label class="vm-check"
                ><input type="checkbox" name="confirm" value="1" required /> I
                confirm these are new vendor records.</label
            >
            <div><button class="button">Validate and import</button></div>
        </form>
    </section>
@endsection
