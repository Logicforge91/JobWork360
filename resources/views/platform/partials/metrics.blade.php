<div class="metric-grid">
    @foreach ([['Total tenants',$tenants,'Registered workspaces'],['Active tenants',$activeTenants,'Workspace enabled'],['Suspended tenants',$suspendedTenants,'Workspace blocked'],['Active subscriptions',$activeSubscriptions,'Effective active-plan records'],['Trials',$trialSubscriptions,'Effective trial records'],['Expiring in 30 days',$expiring,'Current assignments']] as [$label,$value,$detail])
        <section class="metric">
            <span>{{ $label }}</span><strong>{{ number_format($value) }}</strong
            ><small>{{ $detail }}</small>
        </section>
    @endforeach
</div>
