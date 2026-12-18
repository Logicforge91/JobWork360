<?php
namespace App\Modules\Tenancy\Application\Services;
use App\Modules\Jobs\Application\JobService;
use App\Modules\Dispatch\Application\DispatchService;
use App\Modules\Receipts\Application\ReceiptService;
use App\Modules\Reconciliation\Application\ReconciliationService;
use App\Modules\Billing\Application\BillingService;
use App\Modules\Settlement\Application\SettlementService;
use App\Modules\Billing\Infrastructure\BillingRepository;
final class DashboardNavigation {
 public function manufacturer(object $w,$g):array {
  $items=[];
  foreach([
   ['Overview','manufacturer.dashboard',true,null],['Sites','manufacturer.sites',true,null],['Warehouses','manufacturer.warehouses',true,null],
   ['Jobs','jobs.index',JobService::enabled(),'job-01.listJobs'],['Inventory','inventory.balances',config('inventory.enabled'),'mas-02.listStockBalances'],['Materials','inventory.index',config('inventory.enabled'),'mas-02.listItems'],['Vendors','vendormaster.index',config('vendormaster.enabled'),'mas-01.listVendors'],['Dispatch','dispatch.index',DispatchService::enabled(),'dsp-01.listDispatchs'],['Receipts','receipts.index',ReceiptService::enabled(),'rcv-01.listReceipts'],['QC hold','receipts.hold',ReceiptService::enabled(),'rcv-03.listInspectionHold'],['Reconciliation','reconciliation.index',ReconciliationService::enabled(),'rec-03.getJobReconciliation'],['Billing','billing.index',BillingService::enabled(),'fin-01.listInvoices'],['Settlement','settlement.index',SettlementService::enabled(),'fin-06.listSettlements'],['GST','gst.index',config('gst.enabled'),'gst-01.view'],['Compliance','compliance.index',config('documents.enabled'),'doc-01.view'],['MIS','mis.index',config('mis.enabled'),'rpt-01.getDashboard']
  ] as [$label,$route,$enabled,$permission]) if($enabled&&($permission===null||JobService::can($g,$permission))) $items[]=['label'=>$label,'url'=>route($route,$w->slug,false),'key'=>$route];
  return $items;
 }
 public function vendor(object $w):array {
  $items=[];$finance=BillingService::enabled()&&app(BillingRepository::class)->hasVendorGrant($w);
  foreach([['Overview','vendor.dashboard',true],['Jobs','vendor.jobs',true],['Incoming materials','vendor.dispatches',true],['Profile','vendor.profile',true],['Notifications',\App\Modules\Notifications\Application\NotificationCatalog::enabled()?'vendor.notify.inbox':'vendor.notifications',true],['Material custody','vendor.custody',DispatchService::enabled()],['Delivery performance','vendor.mis',config('mis.enabled')&&\App\Modules\Reporting\Application\ReportCatalog::available('vendors')],['Returns','vendor.returns.index',ReceiptService::enabled()],['Reconciliation','vendor.reconciliation',ReconciliationService::enabled()],['Billing','vendor.billing.index',$finance],['Settlement','vendor.settlement.index',$finance&&SettlementService::enabled()]] as [$label,$route,$enabled]) if($enabled&&VendorRole::allows($w->portal_role,$route)) $items[]=['label'=>$label,'url'=>route($route,[$w->slug,$w->vendor_id],false),'key'=>$route];
  return $items;
 }
}
