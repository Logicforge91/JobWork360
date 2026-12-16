<?php

namespace App\Models;

final class MarketingContent
{
    public function features(): array
    {
        return [
            'job-orders' => ['icon' => '01', 'title' => 'Job orders', 'description' => 'Create orders, approve revisions and agree processing rates before material leaves your factory.', 'details' => ['Create and approve job-work orders', 'Freeze approved order revisions', 'Capture vendor decisions and expected return dates'], 'outcome' => 'A shared, approved baseline for every outsourced operation.'],
            'material-tracking' => ['icon' => '02', 'title' => 'Material traceability', 'description' => 'Follow batches, dispatch challans and material custody across external workshops.', 'details' => ['Reserve and allocate warehouse stock', 'Generate delivery challans and QR references', 'Track partial dispatches and receipts by allocation'], 'outcome' => 'Understand where each dispatched quantity is held.'],
            'vendor-portal' => ['icon' => '03', 'title' => 'Vendor collaboration', 'description' => 'Give subcontractors a focused mobile workspace for acknowledgements and return requests.', 'details' => ['Acknowledge material received', 'Update progress and expected completion', 'Request partial or full material return'], 'outcome' => 'Reduce repetitive follow-ups without exposing other vendor records.'],
            'quality' => ['icon' => '04', 'title' => 'Quality & rework', 'description' => 'Record inspections, rejected quantities and corrective work before releasing stock.', 'details' => ['Use inspection templates and measurements', 'Keep uninspected material in quarantine', 'Record rejection, rework and approved dispositions'], 'outcome' => 'Release only authorised quantities into available inventory.'],
            'reconciliation' => ['icon' => '05', 'title' => 'Material reconciliation', 'description' => 'Track returned quantities, approved scrap and outstanding balances in one workflow.', 'details' => ['Reconcile allocation-level custody', 'Record approved loss, scrap and conversions', 'Block operational closure on unresolved discrepancies'], 'outcome' => 'A traceable explanation for material sent, returned and outstanding.'],
            'finance' => ['icon' => '06', 'title' => 'Invoice & payment records', 'description' => 'Match eligible processing quantities to invoices and record external settlements.', 'details' => ['Match invoices against approved billing eligibility', 'Record disputes and approval history', 'Allocate externally recorded payments to invoices'], 'outcome' => 'Verify processing charges without replacing your accounting system.'],
        ];
    }

    public function industries(): array
    {
        return [
            'cnc-machining' => ['title' => 'CNC & precision machining', 'description' => 'Track turned, milled and ground components across specialist workshops.', 'processes' => ['Turning and milling', 'Grinding', 'Dimensional inspection'], 'example' => 'Send 1,000 blanks for machining, record partial returns and reconcile accepted and rejected components.'],
            'automotive' => ['title' => 'Automotive components', 'description' => 'Coordinate outsourced component processing and traceable return inspections.', 'processes' => ['Machining', 'Surface finishing', 'Component inspection'], 'example' => 'Track component batches through outsourced finishing and inspect the returned quantities.'],
            'fabrication' => ['title' => 'Sheet metal & fabrication', 'description' => 'Follow material and processing commitments across cutting and fabrication vendors.', 'processes' => ['Cutting', 'Bending', 'Coating'], 'example' => 'Reconcile sheet and output quantities using approved units and conversion records.'],
            'industrial-components' => ['title' => 'Industrial components', 'description' => 'Manage repeat job-work orders for small engineering businesses.', 'processes' => ['Component processing', 'Assembly', 'Finishing'], 'example' => 'Approve a processing order, acknowledge dispatch and verify the eligible invoice amount.'],
        ];
    }

    public function plans(): array
    {
        return [
            'starter' => ['name' => 'Starter', 'price' => '999', 'summary' => 'For small workshops exploring digital job work.', 'items' => ['One company', 'Proposed 3 internal users', 'Proposed 10 vendors', 'Job orders and challan workflow']],
            'professional' => ['name' => 'Professional', 'price' => '2,499', 'summary' => 'For manufacturers coordinating more subcontractors.', 'items' => ['Proposed 10 internal users', 'Proposed 50 vendors', 'Quality and reconciliation', 'Operational reporting']],
            'enterprise' => ['name' => 'Enterprise', 'price' => '5,999', 'summary' => 'For larger operations evaluating multiple sites.', 'items' => ['Multi-site scope to validate', 'Expanded vendor limits to validate', 'Advanced support options', 'Integration roadmap discussion']],
        ];
    }
}
