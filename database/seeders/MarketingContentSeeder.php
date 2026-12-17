<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class MarketingContentSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        foreach ($this->content() as $section => $entries) {
            foreach ($entries as $sort => $payload) {
                $slug = is_string($sort) ? $sort : $section.'-'.($sort + 1);

                DB::table('marketing_content')->insertOrIgnore([
                    'section' => $section,
                    'slug' => $slug,
                    'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                    'sort_order' => is_string($sort) ? 0 : $sort,
                    'status' => 'published',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function content(): array
    {
        return [
            'features' => [
                'job-orders' => [
                    'icon' => '01',
                    'title' => 'Job orders',
                    'description' => 'Create orders, approve revisions and agree processing rates before material leaves your factory.',
                    'details' => ['Create and approve job-work orders', 'Freeze approved order revisions', 'Capture vendor decisions and expected return dates'],
                    'outcome' => 'A shared, approved baseline for every outsourced operation.',
                ],
                'material-tracking' => [
                    'icon' => '02',
                    'title' => 'Material traceability',
                    'description' => 'Follow batches, dispatch challans and material custody across external workshops.',
                    'details' => ['Reserve and allocate warehouse stock', 'Generate delivery challans and QR references', 'Track partial dispatches and receipts by allocation'],
                    'outcome' => 'Understand where each dispatched quantity is held.',
                ],
                'vendor-portal' => [
                    'icon' => '03',
                    'title' => 'Vendor collaboration',
                    'description' => 'Give subcontractors a focused mobile workspace for acknowledgements and return requests.',
                    'details' => ['Acknowledge material received', 'Update progress and expected completion', 'Request partial or full material return'],
                    'outcome' => 'Reduce repetitive follow-ups without exposing other vendor records.',
                ],
                'quality' => [
                    'icon' => '04',
                    'title' => 'Quality & rework',
                    'description' => 'Record inspections, rejected quantities and corrective work before releasing stock.',
                    'details' => ['Use inspection templates and measurements', 'Keep uninspected material in quarantine', 'Record rejection, rework and approved dispositions'],
                    'outcome' => 'Release only authorised quantities into available inventory.',
                ],
                'reconciliation' => [
                    'icon' => '05',
                    'title' => 'Material reconciliation',
                    'description' => 'Track returned quantities, approved scrap and outstanding balances in one workflow.',
                    'details' => ['Reconcile allocation-level custody', 'Record approved loss, scrap and conversions', 'Block operational closure on unresolved discrepancies'],
                    'outcome' => 'A traceable explanation for material sent, returned and outstanding.',
                ],
                'finance' => [
                    'icon' => '06',
                    'title' => 'Invoice & payment records',
                    'description' => 'Match eligible processing quantities to invoices and record external settlements.',
                    'details' => ['Match invoices against approved billing eligibility', 'Record disputes and approval history', 'Allocate externally recorded payments to invoices'],
                    'outcome' => 'Verify processing charges without replacing your accounting system.',
                ],
            ],
            'industries' => [
                'cnc-machining' => [
                    'title' => 'CNC & precision machining',
                    'description' => 'Track turned, milled and ground components across specialist workshops.',
                    'processes' => ['Turning and milling', 'Grinding', 'Dimensional inspection'],
                    'example' => 'Send 1,000 blanks for machining, record partial returns and reconcile accepted and rejected components.',
                ],
                'automotive' => [
                    'title' => 'Automotive components',
                    'description' => 'Coordinate outsourced component processing and traceable return inspections.',
                    'processes' => ['Machining', 'Surface finishing', 'Component inspection'],
                    'example' => 'Track component batches through outsourced finishing and inspect the returned quantities.',
                ],
                'fabrication' => [
                    'title' => 'Sheet metal & fabrication',
                    'description' => 'Follow material and processing commitments across cutting and fabrication vendors.',
                    'processes' => ['Cutting', 'Bending', 'Coating'],
                    'example' => 'Reconcile sheet and output quantities using approved units and conversion records.',
                ],
                'industrial-components' => [
                    'title' => 'Industrial components',
                    'description' => 'Manage repeat job-work orders for small engineering businesses.',
                    'processes' => ['Component processing', 'Assembly', 'Finishing'],
                    'example' => 'Approve a processing order, acknowledge dispatch and verify the eligible invoice amount.',
                ],
            ],
            'steps' => [
                'plan-the-job' => [
                    'title' => 'Plan the job',
                    'description' => 'Approve quantities, vendor, rate and due date.',
                ],
                'dispatch-material' => [
                    'title' => 'Dispatch material',
                    'description' => 'Allocate stock and issue a delivery challan.',
                ],
                'track-processing' => [
                    'title' => 'Track processing',
                    'description' => 'Receive vendor updates and partial returns.',
                ],
                'verify-and-reconcile' => [
                    'title' => 'Verify & reconcile',
                    'description' => 'Inspect quality, settle material balances and verify invoices.',
                ],
            ],
            'faqs' => [
                'complete-erp' => [
                    'question' => 'Is JobWork360 a complete ERP?',
                    'answer' => 'No. It is being designed as a focused job-work coordination platform that can complement existing accounting and ERP systems. Accounting integration is planned for a later release.',
                ],
                'mobile-vendors' => [
                    'question' => 'Can subcontractors use their phones?',
                    'answer' => 'The product plan includes a responsive vendor portal for acknowledgements, status updates and return requests. Offline functionality is not part of the initial release.',
                ],
                'indian-documents' => [
                    'question' => 'Will it support Indian job-work documentation?',
                    'answer' => 'The planned scope includes delivery challans and material ageing. Statutory exports are deferred and compliance rules require specialist review before commercial use.',
                ],
                'available-now' => [
                    'question' => 'Can I sign up or subscribe now?',
                    'answer' => 'Not yet. JobWork360 is in development. Authentication, subscriptions and manufacturing transactions are not available in this starter.',
                ],
            ],
            'plans' => [
                'starter' => [
                    'name' => 'Starter',
                    'price' => '999',
                    'currency' => 'INR',
                    'summary' => 'For small workshops exploring digital job work.',
                    'items' => ['One company', 'Proposed 3 internal users', 'Proposed 10 vendors', 'Job orders and challan workflow'],
                ],
                'professional' => [
                    'name' => 'Professional',
                    'price' => '2,499',
                    'currency' => 'INR',
                    'summary' => 'For manufacturers coordinating more subcontractors.',
                    'items' => ['Proposed 10 internal users', 'Proposed 50 vendors', 'Quality and reconciliation', 'Operational reporting'],
                ],
                'enterprise' => [
                    'name' => 'Enterprise',
                    'price' => '5,999',
                    'currency' => 'INR',
                    'summary' => 'For larger operations evaluating multiple sites.',
                    'items' => ['Multi-site scope to validate', 'Expanded vendor limits to validate', 'Advanced support options', 'Integration roadmap discussion'],
                ],
            ],
            'calculator' => [
                'reconcile' => [
                    'sent' => 1000,
                    'accepted' => 900,
                    'rejected' => 50,
                    'rate' => 25,
                ],
            ],
        ];
    }
}
