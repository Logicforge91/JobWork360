<nav class="vm-nav" aria-label="Vendor details">
    @foreach (['show'=>['mas-01.getVendor','Profile'],'contacts'=>['mas-01.listContacts','Contacts'],'capabilities'=>['mas-01.listCapabilities','Capabilities'],'rates'=>['mas-03.listRates','Commercial rates'],'documents'=>['mas-01.getVendor','Documents'],'edit'=>['mas-01.updateVendor','Edit profile']] as $page=>[$perm,$label])
        @if (\App\Modules\Tenancy\Application\Services\VendorMasterService::allowed($grants,'tenant.'.$perm))
            <a
                href="{{ route('vendormaster.'.$page,[$workspace->slug,$vendor->id]) }}"
                @if (request()->routeIs('vendormaster.'.$page)) aria-current="page" @endif
                >{{ $label }}</a
            >
        @endif
    @endforeach
    @if (config('vendorportal.enabled') && $grants->contains(\App\Modules\Tenancy\Application\Services\TeamCatalogue::OWNER))
        <a href="{{ route('vendoradmin.show',[$workspace->slug,$vendor->id]) }}"
            >Portal invitations</a
        >
    @endif
</nav>
