@extends ('layouts.manufacturer')
@section ('title','Import material master')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    <section class="panel">
        <p>Upload UTF-8 CSV with at most 200 materials, using existing unit IDs. All rows commit together or none do. Existing SKUs are never overwritten.</p>
        <pre>
sku,description,base_uom_id,precision_digits,batch_required,category,reorder_level</pre
        >
        <form
            class="vm-form"
            method="post"
            enctype="multipart/form-data"
            action="{{ route('inventory.import.store',$workspace->slug) }}"
        >
            @include ('inventory.key')
            <label
                >CSV file<input
                    type="file"
                    name="file"
                    accept=".csv"
                    required /></label
            ><label
                ><input type="checkbox" name="confirm" value="1" required /> I
                reviewed the imported rows.</label
            ><button class="button">Import materials</button>
        </form>
    </section>
@endsection
