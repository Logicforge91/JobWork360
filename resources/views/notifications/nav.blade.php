<div class="job-actions">
@if($vendor||$can('rpt-02.listMyNotifications'))<a class="button" href="{{ route($prefix.'inbox',$scope) }}">Notification centre</a>@endif
@if($can('rpt-02.listReminders'))<a class="button" href="{{ route('notify.rules',$scope) }}">Automation rules</a>@endif
@if($can('rpt-06.manageTemplates'))<a class="button" href="{{ route('notify.templates',$scope) }}">Templates</a>@endif
@if($can('rpt-02.listNotificationDeliveries'))<a class="button" href="{{ route('notify.deliveries',$scope) }}">Delivery history</a>@endif
</div>
