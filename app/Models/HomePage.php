<?php

namespace App\Models;

final class HomePage
{
    public function content(): array
    {
        return [
            'features' => [
                [
                    'icon' => '01',
                    'title' => 'Job orders',
                    'description' =>
                        'Create and approve job-work orders, agree processing rates and track commitments by supplier.',
                ],
                [
                    'icon' => '02',
                    'title' => 'Material traceability',
                    'description' =>
                        'Follow batches, dispatch challans and material custody across external workshops.',
                ],
                [
                    'icon' => '03',
                    'title' => 'Vendor collaboration',
                    'description' =>
                        'Give subcontractors a dedicated space for acknowledgements, progress and return requests.',
                ],
                [
                    'icon' => '04',
                    'title' => 'Quality & rework',
                    'description' =>
                        'Record inspections, rejected quantities and corrective work before releasing stock.',
                ],
                [
                    'icon' => '05',
                    'title' => 'Reconciliation',
                    'description' =>
                        'Track returned material, approved scrap and outstanding balances in one workflow.',
                ],
                [
                    'icon' => '06',
                    'title' => 'Invoice & payment records',
                    'description' =>
                        'Match eligible processing quantities to invoices and record external settlements.',
                ],
            ],

            'steps' => [
                [
                    'title' => 'Plan the job',
                    'description' =>
                        'Approve quantities, vendor, rate and due date.',
                ],
                [
                    'title' => 'Dispatch material',
                    'description' =>
                        'Allocate stock and issue a delivery challan.',
                ],
                [
                    'title' => 'Track processing',
                    'description' =>
                        'Receive vendor updates and partial returns.',
                ],
                [
                    'title' => 'Verify & reconcile',
                    'description' =>
                        'Inspect quality, settle material balances and verify invoices.',
                ],
            ],

            'industries' => [
                'CNC & precision machining',
                'Automotive components',
                'Sheet metal & fabrication',
                'Industrial component manufacturers',
            ],

            'faqs' => [
                [
                    'question' => 'Is JobWork360 a complete ERP?',
                    'answer' =>
                        'No. It is being designed as a focused job-work coordination platform that can complement existing accounting and ERP systems. Accounting integration is planned for a later release.',
                ],
                [
                    'question' => 'Can subcontractors use their phones?',
                    'answer' =>
                        'The product plan includes a responsive vendor portal for acknowledgements, status updates and return requests. Offline functionality is not part of the initial release.',
                ],
                [
                    'question' =>
                        'Will it support Indian job-work documentation?',
                    'answer' =>
                        'The planned scope includes delivery challans and material ageing. Statutory exports are deferred and compliance rules require specialist review before commercial use.',
                ],
                [
                    'question' => 'Can I sign up or subscribe now?',
                    'answer' =>
                        'Not yet. JobWork360 is in development. Authentication, subscriptions and manufacturing transactions are not available in this starter.',
                ],
            ],
        ];
    }
}
