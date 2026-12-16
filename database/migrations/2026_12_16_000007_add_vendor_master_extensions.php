<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  foreach(['vendors','vendor_contacts','vendor_capabilities','vendor_rates','vendor_portal_invitations','audit_events','idempotency_requests'] as $table) {
   if(!Schema::hasTable($table)) throw new \RuntimeException("Missing baseline table {$table}; initialize the baseline first.");
  }
  Schema::table('vendors',fn(Blueprint $t)=>$t->unsignedInteger('profile_version')->default(1));
  Schema::create('vendor_document_register',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('tenant_id');$t->unsignedBigInteger('vendor_id');
   $t->string('document_type',32);$t->string('reference',160);$t->date('issued_on')->nullable();$t->date('expires_on')->nullable();$t->string('status',32)->default('active');$t->timestamps(6);
   $t->unique(['tenant_id','vendor_id','document_type','reference'],'vdr_reference_unique');
   $t->foreign(['tenant_id','vendor_id'],'vdr_vendor_fk')->references(['tenant_id','id'])->on('vendors');
  });
 }
 public function down():void {Schema::dropIfExists('vendor_document_register');Schema::table('vendors',fn(Blueprint $t)=>$t->dropColumn('profile_version'));}
};
