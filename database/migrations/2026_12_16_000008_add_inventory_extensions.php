<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  foreach(['items','uoms','item_batches','item_uoms','stock_locations','stock_balances','stock_events','stock_movements'] as $table) if(!Schema::hasTable($table)) throw new RuntimeException('Missing baseline: '.$table);
  Schema::table('items',function(Blueprint $t){$t->string('category',100)->nullable();$t->decimal('reorder_level',20,6)->default(0);$t->unsignedInteger('profile_version')->default(1);});
  Schema::create('inventory_postings',function(Blueprint $t){$t->id();$t->unsignedBigInteger('tenant_id');$t->unsignedBigInteger('membership_id');$t->uuid('request_key');$t->char('payload_hash',64);$t->unsignedBigInteger('event_id')->nullable();$t->timestamps(6);$t->unique(['tenant_id','request_key'],'inv_post_key');$t->foreign(['tenant_id','membership_id'],'inv_post_member')->references(['tenant_id','id'])->on('tenant_memberships');$t->foreign(['tenant_id','event_id'],'inv_post_event')->references(['tenant_id','id'])->on('stock_events');});
 }
 public function down():void {throw new RuntimeException('Forward-only inventory migration; restore a verified backup rather than dropping ledger provenance.');}
};