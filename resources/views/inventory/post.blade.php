@extends ('layouts.manufacturer')
@section ('title','Post inventory movement')
@section ('description','Each confirmed transaction posts an immutable movement and atomically updates physical balances. Use base units only.')
@section ('content')
    @php ($owner=$grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
    @php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
    @include ('inventory.nav')
    <section class="panel">
        <form
            class="vm-form"
            method="post"
            action="{{ route('inventory.post.store',$workspace->slug) }}"
        >
            @include ('inventory.key')
            <label
                >Transaction type<select name="type">
                    <option value="opening">
                        Opening stock (once per lot/location)
                    </option>
                    @if ($owner)
                        <option value="transfer">Same-site transfer</option>
                        <option value="adjust_in">Positive adjustment</option>
                        <option value="adjust_out">Negative adjustment</option>
                    @endif</select></label
            ><label
                >Physical location<select name="location_id" required>
                    <option value="">Select</option>
                    @foreach ($locations as $l)
                        <option value="{{ $l->id }}">
                            {{ $l->code }} · Site #{{ $l->site_id }}
                        </option>
                    @endforeach</select></label
            ><label
                >Destination (transfer only)<select name="destination_id">
                    <option value="">Not applicable</option>
                    @foreach ($locations as $l)
                        <option value="{{ $l->id }}">
                            {{ $l->code }} · Site #{{ $l->site_id }}
                        </option>
                    @endforeach</select></label
            ><label
                >Batch<select name="batch_id" required>
                    <option value="">Choose</option>
                    @foreach ($batches as $b)
                        <option value="{{ $b->id }}">
                            {{ $b->lot_no }} · Material #{{ $b->item_id }}
                        </option>
                    @endforeach</select></label
            ><label
                >Base quantity<input
                    name="quantity"
                    inputmode="decimal"
                    required /></label
            ><label
                >Reason / stock count reference<textarea
                    name="reason"
                    maxlength="500"
                    required
                ></textarea></label
            ><label
                ><input type="checkbox" name="confirm" value="1" required /> I
                have verified the quantity, lot and locations.</label
            ><button class="button">Confirm and post</button>
        </form>
    </section>
@endsection
