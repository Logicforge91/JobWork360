<?php
namespace App\Http\Controllers\Api;
use App\Modules\Tenancy\Application\Services\{WorkspaceAccess,VendorWorkspace,SessionRegistry};
use App\Modules\Jobs\Application\JobService;
use App\Modules\Jobs\Infrastructure\JobRepository;
use Illuminate\Http\Request;
final class SpaController {
 public function session(Request $r,WorkspaceAccess $a,VendorWorkspace $v) {
  $items=collect(); $nav=app(\App\Modules\Tenancy\Application\Services\DashboardNavigation::class);
  if(config('manufacturer.enabled') && config('team.enabled')) foreach($a->list($r->user()->id) as $w) $items->push(['slug'=>$w->slug,'name'=>$w->legal_name,'vendorId'=>null,'modules'=>$nav->manufacturer($w,$a->permissions($w->tenant_id,$w->membership_id))]);
  if(config('vendorportal.enabled')) foreach($v->list($r->user()->id) as $w) $items->push(['slug'=>$w->slug,'name'=>$w->display_name.' / '.$w->legal_name,'vendorId'=>(string)$w->vendor_id,'modules'=>$nav->vendor($w)]);
  return response()->json(['name'=>$r->user()->name,'workspaces'=>$items]);
 }
 public function manufacturer(Request $r,WorkspaceAccess $a,JobRepository $repo) {
  abort_unless(config('manufacturer.enabled')&&config('team.enabled'),404);
  $w=$a->resolve($r->user()->id,(string)$r->route('tenantSlug'));
  $g=$a->permissions($w->tenant_id,$w->membership_id);
  abort_unless(JobService::enabled(),404);
  abort_unless(JobService::can($g,'job-01.listJobs'),403);
  $r->validate(['page'=>'sometimes|integer|min:1|max:10000']);
  $p=$repo->orders($w)->select('id','status','created_at')->orderByDesc('id')->paginate(25);
  return $this->page($p);
 }
 public function vendor(Request $r,VendorWorkspace $v) {
  abort_unless(config('vendorportal.enabled'),404);
  $w=$v->resolve($r->user()->id,(string)$r->route('tenantSlug'),(string)$r->route('vendorId'));
  $r->validate(['page'=>'sometimes|integer|min:1|max:10000']);
  abort_unless(\App\Modules\Tenancy\Application\Services\VendorRole::allows($w->portal_role,'vendor.jobs'),403); return $this->page($v->jobs($w));
 }
 private function page($p) {return response()->json(['data'=>collect($p->items())->map(fn($j)=>['id'=>(string)$j->id,'status'=>$j->status,'created_at'=>$j->created_at,'display_no'=>$j->display_no??null]),'page'=>$p->currentPage(),'last_page'=>$p->lastPage()]);}
 public function logout(Request $r,SessionRegistry $s) {$s->end($r);return response()->noContent();}
}
