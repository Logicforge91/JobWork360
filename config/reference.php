<?php

return [
    'inventory' => [
        'dimensions' => [
            'count' => 'Count',
            'mass' => 'Mass',
            'length' => 'Length',
            'area' => 'Area',
            'volume' => 'Volume',
            'time' => 'Time',
        ],
        'posting_types' => [
            'opening' => 'Opening stock (once per lot/location)',
            'transfer' => 'Same-site transfer',
            'adjust_in' => 'Positive adjustment',
            'adjust_out' => 'Negative adjustment',
        ],
    ],
    'jobs' => [
        'statuses' => [
            'draft' => 'Draft',
            'submitted' => 'Submitted',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'accepted' => 'Accepted',
            'in_progress' => 'In progress',
            'cancelled' => 'Cancelled',
        ],
        'billing_basis' => [
            'dispatched' => 'Dispatched',
            'processed' => 'Processed',
            'accepted' => 'Accepted',
        ],
        'decisions' => [
            'accept' => 'Accept assignment',
            'reject' => 'Decline assignment',
            'propose_date' => 'Propose a new due date',
        ],
        'progress_stages' => [
            'started' => 'Started',
            'processing' => 'Processing',
            'ready_for_return' => 'Ready for return',
            'delayed' => 'Delayed',
        ],
    ],
    'platform' => [
        'tenant_statuses' => [
            'active' => 'Active',
            'suspended' => 'Suspended',
            'provisioning' => 'Provisioning',
        ],
        'tenant_access_statuses' => ['active', 'suspended'],
        'subscription_statuses' => [
            'trial' => 'Trial',
            'active' => 'Active',
        ],
    ],
    'team' => [
        'member_statuses' => [
            'active' => 'Active',
            'suspended' => 'Suspended',
        ],
    ],
    'vendor_master' => [
        'statuses' => [
            'active' => 'Active',
            'suspended' => 'Suspended',
            'inactive' => 'Inactive',
        ],
        'transition_statuses' => ['active', 'suspended'],
        'capability_statuses' => [
            'active' => 'Active',
            'inactive' => 'Inactive',
        ],
        'rate_actions' => [
            'submit' => 'Submit',
            'approve' => 'Approve',
            'reject' => 'Reject',
        ],
        'document_types' => [
            'gst_registration' => 'GST registration',
            'quality_certificate' => 'Quality certificate',
            'agreement' => 'Agreement',
            'insurance' => 'Insurance',
            'other' => 'Other',
        ],
    ],
];
