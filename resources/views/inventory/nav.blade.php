@php ($can=fn($p)=>\App\Modules\Inventory\Application\InventoryService::allowed($grants,'tenant.'.$p))
<div class="vm-nav" aria-label="Inventory navigation">
    @foreach (['index'=>['mas-02.listItems','Materials'],'units'=>['mas-02.listUnits','Units'],'batches'=>['mas-02.listBatchs','Batches'],'conversions'=>['mas-02.listItemUnits','Conversions'],'locations'=>['mas-02.listStockLocations','Locations'],'balances'=>['mas-02.listStockBalances','Balances'],'ledger'=>['rcv-04.listStockMovements','Ledger'],'low'=>['mas-02.listStockBalances','Low stock'],'postForm'=>['mas-02.postOpeningStock','Post stock'],'importPage'=>['mas-02.createItem','Import']] as $route=>[$permission,$label])
        @if ($can($permission))
            <a
                href="{{ route('inventory.'.$route,$workspace->slug) }}"
                @if (request()->routeIs('inventory.'.$route)) aria-current="page" @endif
                >{{ $label }}</a
            >
        @endif
    @endforeach
</div>
