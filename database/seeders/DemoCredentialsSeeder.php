<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\{DB,Hash};
use App\Modules\Tenancy\Application\Services\{ProvisionWorkspace,TeamCatalogue};
use App\Modules\Tenancy\Infrastructure\Models\User;
final class DemoCredentialsSeeder extends Seeder {
 public function run():void {
  if(!app()->environment('local','testing') || !config('demo.enabled') || !config('team.enabled')) throw new \RuntimeException('Demo disabled.');
  $db=DB::connection()->getDatabaseName();
  if(!preg_match('/^jw_demo_[a-z0-9_]+$/D',$db)) throw new \RuntimeException('Demo requires local/testing, explicit opt-in, team enabled and dedicated jw_demo_* database.');
  $password=config('demo.password');
  if(!is_string($password)||strlen($password)<16) throw new \RuntimeException('Set a local demo password of at least 16 characters.');
  DB::transaction(function()use($password){
   if(DB::table('users')->where('email','manufacturer@jobwork360.test')->exists()) throw new \RuntimeException('Demo already exists; no credentials changed. Use a new disposable database for another run.');
   if(DB::table('users')->exists() || DB::table('tenants')->exists()) throw new \RuntimeException('Demo requires an empty identity and tenant database.');
   app(TeamCatalogue::class)->seed();
   $make=function($key,$name)use($password){return User::forceCreate(['email'=>$key.'@jobwork360.test','name'=>$name,'password_hash'=>Hash::make($password),'status'=>'active','auth_version'=>1,'email_verified_at'=>now()]);};
   $owner=app(ProvisionWorkspace::class)->create(['email'=>'manufacturer@jobwork360.test','name'=>'Manufacturer Admin','company'=>'Demo Factory','password'=>$password]);
   $owner->forceFill(['email_verified_at'=>now()])->save();
   $m=DB::table('tenant_memberships')->where('user_id',$owner->id)->first();$t=$m->tenant_id;
   $site=DB::table('sites')->where('tenant_id',$t)->first();
   foreach(['superadmin'=>'super_admin','platformviewer'=>'platform_viewer','billingoperator'=>'billing_operator'] as $key=>$role){$u=$make($key,$role);DB::table('platform_admins')->insert(['user_id'=>$u->id,'role_code'=>$role,'granted_at'=>now()]);}
   $member=function($u)use($t){return DB::table('tenant_memberships')->insertGetId(['tenant_id'=>$t,'user_id'=>$u->id,'status'=>'active','activated_at'=>now()]);};
   foreach(config('demo.roles') as $key=>$def){$u=$make($key,$def['name']);$mid=$member($u);$rid=DB::table('roles')->insertGetId(['tenant_id'=>$t,'name'=>$def['name'],'status'=>'active']);foreach(array_unique(array_merge([TeamCatalogue::WORKSPACE],$def['permissions'])) as $code){$pid=DB::table('permissions')->where('code',$code)->value('id');if(!$pid)throw new \RuntimeException('Unknown permission '.$code);DB::table('role_permissions')->insert(['tenant_id'=>$t,'role_id'=>$rid,'permission_id'=>$pid]);}DB::table('membership_roles')->insert(['tenant_id'=>$t,'membership_id'=>$mid,'role_id'=>$rid]);DB::table('membership_sites')->insert(['tenant_id'=>$t,'membership_id'=>$mid,'site_id'=>$site->id]);}
   $vendor=DB::table('vendors')->insertGetId(['tenant_id'=>$t,'code'=>'DEMO-V1','legal_name'=>'Demo Cutting Works','display_name'=>'Demo Cutting Works']);
   foreach(['vendoradmin','vendorsupervisor','vendoroperator','vendoraccounts'] as $key){$u=$make($key,$key);$mid=$member($u);$contact=DB::table('vendor_contacts')->insertGetId(['tenant_id'=>$t,'vendor_id'=>$vendor,'name'=>$key,'email'=>$u->email]);DB::table('vendor_memberships')->insert(['tenant_id'=>$t,'vendor_id'=>$vendor,'membership_id'=>$mid,'contact_id'=>$contact,'portal_role'=>['vendoradmin'=>'admin','vendorsupervisor'=>'supervisor','vendoroperator'=>'operator','vendoraccounts'=>'accountant'][$key]]); if(in_array($key,['vendoradmin','vendoraccounts'],true)) DB::table('managed_vendor_billing_grants')->insert(['tenant_id'=>$t,'vendor_membership_id'=>DB::table('vendor_memberships')->where('tenant_id',$t)->where('membership_id',$mid)->value('id'),'changed_by'=>$m->id,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);}
   $process=DB::table('processes')->insertGetId(['tenant_id'=>$t,'code'=>'CUT','name'=>'Cutting']);DB::table('vendor_capabilities')->insert(['tenant_id'=>$t,'vendor_id'=>$vendor,'process_id'=>$process]);
   $unit=DB::table('uoms')->insertGetId(['tenant_id'=>$t,'code'=>'KG','name'=>'Kilogram','dimension'=>'mass','precision_digits'=>3]);
   $item=DB::table('items')->insertGetId(['tenant_id'=>$t,'sku'=>'DEMO-STEEL','description'=>'Demo steel','base_uom_id'=>$unit,'precision_digits'=>3]);
   $batch=DB::table('item_batches')->insertGetId(['tenant_id'=>$t,'item_id'=>$item,'lot_no'=>'DEMO-LOT']);
   $warehouse=DB::table('warehouses')->where('tenant_id',$t)->where('site_id',$site->id)->first();
   $scope=['tenant_id'=>$t,'site_id'=>$site->id,'legal_entity_id'=>$site->legal_entity_id];
   $location=DB::table('stock_locations')->insertGetId($scope+['warehouse_id'=>$warehouse->id,'code'=>'DEMO-STOCK','bucket'=>'warehouse_available']);
   $source=DB::table('stock_locations')->insertGetId($scope+['code'=>'SYS-VIRTUAL-SOURCE','bucket'=>'virtual_source']);
   $key=(string)\Illuminate\Support\Str::uuid();$hash=hash('sha256','demo-opening-'.$key);
   $posting=DB::table('inventory_postings')->insertGetId(['tenant_id'=>$t,'membership_id'=>$m->id,'request_key'=>$key,'payload_hash'=>$hash,'created_at'=>now(),'updated_at'=>now()]);
   $event=DB::table('stock_events')->insertGetId(['tenant_id'=>$t,'event_type'=>'opening','source_type'=>'inventory_posting','source_id'=>$posting,'idempotency_key'=>'inventory:'.$key,'payload_hash'=>$hash,'effective_at'=>now(),'posted_at'=>now(),'posted_by'=>$m->id,'reason'=>'Local demo opening stock']);
   DB::table('stock_movements')->insert(['tenant_id'=>$t,'event_id'=>$event,'line_no'=>1,'batch_id'=>$batch,'from_location_id'=>$source,'to_location_id'=>$location,'base_quantity'=>'100.000000']);
   DB::table('stock_balances')->insert(['tenant_id'=>$t,'location_id'=>$location,'batch_id'=>$batch,'quantity'=>'100.000000']);
   DB::table('inventory_postings')->where('id',$posting)->update(['event_id'=>$event,'updated_at'=>now()]);
   $checker=DB::table('tenant_memberships')->where('tenant_id',$t)->where('user_id',DB::table('users')->where('email','plantmanager@jobwork360.test')->value('id'))->value('id');
   $rate=DB::table('vendor_rates')->insertGetId(['tenant_id'=>$t,'vendor_id'=>$vendor,'item_id'=>$item,'process_id'=>$process,'uom_id'=>$unit,'version'=>1,'billing_basis'=>'dispatched','unit_rate'=>'12.00','effective_from'=>now()->subDay(),'status'=>'approved','approved_by'=>$checker]);
   $job=DB::table('job_orders')->insertGetId(['tenant_id'=>$t,'site_id'=>$site->id,'vendor_id'=>$vendor,'process_id'=>$process,'created_by'=>$m->id]);
   DB::table('managed_job_workflows')->insert(['tenant_id'=>$t,'job_id'=>$job,'created_at'=>now(),'updated_at'=>now()]);
   $rev=DB::table('job_revisions')->insertGetId(['tenant_id'=>$t,'job_id'=>$job,'revision_no'=>1,'created_by'=>$m->id,'planned_dispatch'=>now()->toDateString(),'due_date'=>now()->addDays(7)->toDateString()]);
   $line=DB::table('job_lines')->insertGetId(['tenant_id'=>$t,'job_id'=>$job,'line_no'=>1,'item_id'=>$item]);
   DB::table('job_revision_lines')->insert(['tenant_id'=>$t,'revision_id'=>$rev,'job_line_id'=>$line,'uom_id'=>$unit,'quantity'=>'10','base_quantity'=>'10','rate_id'=>$rate,'unit_rate'=>'12.00','billing_uom_id'=>$unit,'billing_basis'=>'dispatched','description_snapshot'=>'Demo steel','rate_snapshot'=>json_encode(['rate_id'=>(string)$rate,'version'=>1,'unit_rate'=>'12.00000000','billing_basis'=>'dispatched','currency'=>'INR','effective_from'=>now()->subDay()->toDateTimeString(),'effective_to'=>null])]);
  });
  $this->command?->info('30 demo identities created. Enroll MFA individually before access.');
 }
}