<?php
namespace App\Modules\Tenancy\Application\Services;
final class VendorRole {
 public const ROLES=['admin','supervisor','operator','accountant','legacy'];
 public static function allows(string $role,string $route):bool {
  if(!in_array($role,self::ROLES,true)) return false;
  if(in_array($route,['vendor.dashboard','vendor.profile','vendor.notifications','vendor.notify.inbox','vendor.notify.read','vendor.notify.preference'],true)) return true;
  if(in_array($route,['vendor.jobs','vendor.job'],true)) return true;
  if(in_array($route,['vendor.dispatches','vendor.custody','vendor.receipt','vendor.reconciliation','vendor.returns.index','vendor.mis'],true)) return $role!=='accountant';
  if(in_array($route,['vendor.report','vendor.jobs.progress','vendor.returns.store','vendor.returns.cancel'],true)) return in_array($role,['admin','supervisor','operator','legacy'],true);
  if($route==='vendor.jobs.decision') return in_array($role,['admin','supervisor','legacy'],true);
  if(in_array($route,['vendor.billing.index','vendor.billing.export','vendor.billing.show','vendor.billing.printRecord','vendor.billing.create','vendor.billing.addLine','vendor.billing.removeLine','vendor.billing.submit','vendor.billing.cancel','vendor.settlement.index','vendor.settlement.account','vendor.settlement.export'],true)) return in_array($role,['admin','accountant','legacy'],true);
  return false;
 }
}
