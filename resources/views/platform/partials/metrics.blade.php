<div class="jw-bento" aria-label="Platform metrics">
    @foreach ([['Total tenants',$tenants,'Registered workspaces'],['Active tenants',$activeTenants,'Workspace enabled'],['Suspended tenants',$suspendedTenants,'Workspace blocked'],['Active subscriptions',$activeSubscriptions,'Effective active-plan records'],['Trials',$trialSubscriptions,'Effective trial records'],['Expiring in 30 days',$expiring,'Current assignments']] as [$label,$value,$detail])
        <section class="metric jw-card jw-span-4">
            <span class="jw-card__label">{{ $label }}</span><strong class="jw-card__value">{{ number_format($value) }}</strong
            ><small>{{ $detail }}</small>
        </section>
    @endforeach
</div>
