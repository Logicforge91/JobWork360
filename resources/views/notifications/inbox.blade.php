@extends($vendor?'layouts.vendor':'layouts.manufacturer')
@section('title','Notification centre')
@section('description','Your authorized operational notifications and email preference.')
@section('content')
@include('notifications.nav')
<section class="panel">
 <h2>Email preference</h2>
 <p>Optional generic sign-in notices for rules with email enabled. Report details and financial information remain in JobWork360. @if(!config('notifications.email_enabled')) Email delivery is currently disabled by the operator. @endif</p>
 <form class="job-form" method="post" action="{{ route($prefix.'preference',$scope) }}">@include('billing.fields')
  <label>Receive email notices<select name="email_opt_in"><option value="0" @selected(!$email)>No</option><option value="1" @selected($email)>Yes</option></select></label>
  <button class="button">Save preference</button>
 </form>
</section>
<section class="panel">
 <div class="job-actions"><a class="button {{ !$unread?'primary':'' }}" href="{{ route($prefix.'inbox',$scope) }}">All</a><a class="button {{ $unread?'primary':'' }}" href="{{ route($prefix.'inbox',$scope+['unread'=>1]) }}">Unread</a></div>
 <div class="table-wrap"><table><thead><tr><th>Status</th><th>Notification</th><th>Received UTC</th><th>Open record</th><th>Action</th></tr></thead><tbody>
 @forelse($items as $item)
 <tr><td>{{ $item->read_at?'Read':'Unread' }}</td><td><strong>{{ $item->subject }}</strong><p>{{ $item->body }}</p></td><td>{{ $item->delivered_at }}</td>
 <td>@if($item->target_type==='job_order')<a class="button" href="{{ route($vendor?'vendor.job':'jobs.show',array_merge($scope,[$item->target_id])) }}">View job</a>
 @elseif(!$vendor&&$item->target_type==='vendor_invoice')<a class="button" href="{{ route('billing.show',array_merge($scope,[$item->target_id])) }}">View invoice</a>@endif</td>
 <td>@if(!$item->read_at)<form method="post" action="{{ route($prefix.'read',array_merge($scope,[$item->id])) }}">@csrf<button class="button">Mark read</button></form>@endif</td></tr>
 @empty<tr><td colspan="5">No currently authorized notifications in this page.</td></tr>@endforelse
 </tbody></table></div>
 @if($before)<a class="button" href="{{ route($prefix.'inbox',$scope+['before'=>$before,'unread'=>$unread?'1':null]) }}">Older records</a>@endif
</section>
@endsection
