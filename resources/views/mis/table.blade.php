<div class="job-kpis">@foreach($report['metrics'] as $label=>$value)<article class="panel"><span>{{ $label }}</span><strong>{{ $value }}</strong></article>@endforeach</div>
<section class="panel"><h2>{{ $report['title'] }}</h2><p class="muted">{{ $report['note'] }}</p><p class="muted">Generated {{ $report['generated_at'] }} · {{ count($report['rows']) }} rows · @foreach($report['filters'] as $key=>$val){{ str_replace('_',' ',$key) }}: {{ $val??'all' }}{{ !$loop->last?' · ':'' }}@endforeach</p>
<div class="table-wrap"><table><thead><tr>@foreach($report['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@forelse($report['rows'] as $row)<tr>@foreach(array_keys($report['columns']) as $key)<td>{{ $row[$key]??'—' }}
@if(in_array($key,['on_time_percent','rejection_percent','terminal_percent'],true)&&isset($row[$key])&&is_numeric($row[$key])&&$row[$key]>=0&&$row[$key]<=100)
<meter min="0" max="100" value="{{ $row[$key] }}" aria-label="{{ $report['columns'][$key] }}: {{ $row[$key] }}%">{{ $row[$key] }}%</meter>
@endif
</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($report['columns']) }}">No records for the selected filters.</td></tr>@endforelse
</tbody></table></div></section>