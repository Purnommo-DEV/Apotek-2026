<?php

return [
    'schema_version' => '1.0',
    'layout_version' => '1.0',
    'authoritative_enabled' => env('DOCUMENT_PLATFORM_AUTHORITATIVE_ENABLED', false),
    'preview_enabled' => env('DOCUMENT_PLATFORM_PREVIEW_ENABLED', true),
    'storage_disk' => env('DOCUMENT_PLATFORM_STORAGE_DISK', 'local'),
    'lock_store' => env('DOCUMENT_PLATFORM_LOCK_STORE', env('CACHE_STORE', 'database')),
    'issue_lock_seconds' => (int) env('DOCUMENT_PLATFORM_ISSUE_LOCK_SECONDS', 180),
    'issue_lock_wait_seconds' => (int) env('DOCUMENT_PLATFORM_ISSUE_LOCK_WAIT_SECONDS', 10),
    'preview_retention_days' => (int) env('DOCUMENT_PLATFORM_PREVIEW_RETENTION_DAYS', 7),
    'synchronous_batch_limit' => (int) env('DOCUMENT_PLATFORM_SYNCHRONOUS_BATCH_LIMIT', 100),
    'supported_formats' => ['pdf', 'xlsx', 'print_html'],
    'permissions' => [
        'view' => 'regulatory.view',
        'resolve' => 'regulatory.resolve',
        'generate' => 'regulatory.generate',
        'issue' => 'regulatory.issue',
        'sign' => 'regulatory.sign',
        'download' => 'regulatory.download',
        'print' => 'regulatory.print',
        'reprint' => 'regulatory.reprint',
        'archive' => 'regulatory.archive',
        'templates' => 'regulatory.templates.manage',
        'audit' => 'regulatory.audit.view',
    ],
    'performance' => [
        'render_warning_ms' => 500,
        'single_document_timeout_seconds' => 120,
        'worker_memory_limit' => '384M',
    ],
    'renderer_versions' => [
        'spreadsheet' => 'phpoffice-phpspreadsheet-5',
        'pdf' => 'phpoffice-phpspreadsheet-pdf-tcpdf-1',
        'print_html' => 'blade-free-canonical-html-1',
    ],
];
