<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void { Schema::table('vendor_memberships',fn(Blueprint $t)=>$t->string('portal_role',32)->default('legacy')); }
 public function down():void { Schema::table('vendor_memberships',fn(Blueprint $t)=>$t->dropColumn('portal_role')); }
};