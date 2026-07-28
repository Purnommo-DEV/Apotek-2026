<?php

use App\Enums\PurchaseStatus;

return [
    'schema_version' => '1.0',
    'canonicalization_version' => '1',

    /*
    |--------------------------------------------------------------------------
    | Activation Guard
    |--------------------------------------------------------------------------
    |
    | Part 3 operates in preview and shadow mode. Official document issuance
    | remains disabled until the Enterprise Document Platform is certified.
    |
    */
    'authoritative_enabled' => env('REGULATORY_AUTHORITATIVE_ENABLED', false),
    'shadow_enabled' => env('REGULATORY_SHADOW_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Regulatory Sandbox
    |--------------------------------------------------------------------------
    |
    | The sandbox is opt-in and is never allowed to use the configured source
    | database. Its dataset is synthetic, clearly marked, and replaceable by
    | production regulatory master data without changing the resolver.
    |
    */
    'sandbox' => [
        'enabled' => env('REGULATORY_SANDBOX_ENABLED', false),
        'database_suffix' => '_regulatory_sandbox',
        'dataset' => 'ERP-V22-005B',
        'version' => '1.0',
        'target_purchase_orders' => (int) env('REGULATORY_SANDBOX_PURCHASE_ORDERS', 1000),
        'allowed_environments' => ['local', 'testing'],
    ],

    'eligible_purchase_statuses' => [
        PurchaseStatus::Approved->value,
        PurchaseStatus::Ordered->value,
        PurchaseStatus::PartiallyReceived->value,
        PurchaseStatus::FullyReceived->value,
        PurchaseStatus::Received->value,
        PurchaseStatus::Closed->value,
    ],

    'permissions' => [
        'preview' => 'regulatory.resolve',
        'shadow' => 'regulatory.resolve',
        'generate' => 'regulatory.generate',
        'issue' => 'regulatory.issue',
        'registry' => 'regulatory.view',
        'audit' => 'regulatory.audit.view',
    ],

    'performance' => [
        'resolve_p95_ms' => 250,
        'package_snapshot_p95_ms' => 500,
        'warning_duration_ms' => 500,
    ],

    /*
    | Exact legacy identities are interpreted only by the compatibility adapter.
    | They never participate in target regulatory resolution.
    */
    'legacy_category_map' => [
        'regular' => [
            'category_code' => 'regular_drug',
            'document_type_code' => 'REGULAR_DRUG_ORDER',
        ],
        'oot' => [
            'category_code' => 'oot',
            'document_type_code' => 'OOT_ORDER',
        ],
        'prekursor' => [
            'category_code' => 'precursor',
            'document_type_code' => 'PRECURSOR_ORDER',
        ],
        'precursor' => [
            'category_code' => 'precursor',
            'document_type_code' => 'PRECURSOR_ORDER',
        ],
        'psychotropic' => [
            'category_code' => 'psychotropic',
            'document_type_code' => 'PSYCHOTROPIC_ORDER',
        ],
        'narcotic' => [
            'category_code' => 'narcotic',
            'document_type_code' => 'NARCOTIC_ORDER',
        ],
        'medical_device' => [
            'category_code' => 'medical_device',
            'document_type_code' => 'MEDICAL_DEVICE_ORDER',
        ],
        'bmhp' => [
            'category_code' => 'medical_device',
            'document_type_code' => 'BMHP_ORDER',
        ],
        'natural_medicine' => [
            'category_code' => 'natural_medicine',
            'document_type_code' => 'STANDARD_PURCHASE_ORDER',
        ],
        'cosmetic' => [
            'category_code' => 'cosmetic',
            'document_type_code' => 'STANDARD_PURCHASE_ORDER',
        ],
        'health_supplement' => [
            'category_code' => 'health_supplement',
            'document_type_code' => 'STANDARD_PURCHASE_ORDER',
        ],
        'quasi_drug' => [
            'category_code' => 'quasi_drug',
            'document_type_code' => 'STANDARD_PURCHASE_ORDER',
        ],
        'pkrt' => [
            'category_code' => 'pkrt',
            'document_type_code' => 'STANDARD_PURCHASE_ORDER',
        ],
        'non_regulated_procurement' => [
            'category_code' => 'non_regulated_procurement',
            'document_type_code' => 'STANDARD_PURCHASE_ORDER',
        ],
    ],
];
