<div class="job-actions">
@if($can('rpt-01.getDashboard'))<a class="button" href="{{ route('mis.index',$scope) }}">MIS dashboard</a>@endif
@if($can('rpt-01.listSavedFilters'))<a class="button" href="{{ route('mis.filters',$scope) }}">Saved filters</a>@endif
@if($can('rpt-05.manageSchedules'))<a class="button" href="{{ route('mis.schedules',$scope) }}">Scheduled reports</a>@endif
@if($can('rpt-05.finance')&&$can('rpt-01.runReport')&&\App\Modules\Reporting\Application\ReportCatalog::available('margin'))<a class="button" href="{{ route('mis.costs',$scope) }}">Job cost assumptions</a>@endif
</div>