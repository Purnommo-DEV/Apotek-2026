<?php

return [
    'bootstrap_admin' => [
        'name' => env('INITIAL_ADMIN_NAME'),
        'email' => env('INITIAL_ADMIN_EMAIL'),
        'password' => env('INITIAL_ADMIN_PASSWORD'),
    ],

    'health' => [
        'storage_disk' => env('HEALTH_STORAGE_DISK', 'local'),
    ],

    'backup' => [
        'schedule_enabled' => (bool) env('BACKUP_SCHEDULE_ENABLED', true),
        'schedule_time' => env('BACKUP_SCHEDULE_TIME', '01:00'),
        'prune_time' => env('BACKUP_PRUNE_TIME', '02:15'),
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
        'signing_key' => env('BACKUP_SIGNING_KEY'),
        'recovery_point_lock_wait_seconds' => (int) env('RECOVERY_POINT_LOCK_WAIT_SECONDS', 30),
        'attachment_lock_wait_seconds' => (int) env('ATTACHMENT_RECOVERY_LOCK_WAIT_SECONDS', 3),
        'active_transaction_wait_seconds' => (int) env('RECOVERY_ACTIVE_TRANSACTION_WAIT_SECONDS', 30),
        'active_transaction_poll_milliseconds' => (int) env('RECOVERY_ACTIVE_TRANSACTION_POLL_MILLISECONDS', 100),
        'active_transaction_quiet_milliseconds' => (int) env('RECOVERY_ACTIVE_TRANSACTION_QUIET_MILLISECONDS', 500),
        'storage_disks' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('BACKUP_STORAGE_DISKS', 'local,public'))
        ))),
    ],

    'audit' => [
        'retention_days' => (int) env('AUDIT_LOG_RETENTION_DAYS', 365),
        'login_history_retention_days' => (int) env('LOGIN_HISTORY_RETENTION_DAYS', 365),
    ],
];
