<?php

return [
    'health' => [
        'storage_disk' => env('HEALTH_STORAGE_DISK', 'local'),
    ],

    'backup' => [
        'schedule_enabled' => (bool) env('BACKUP_SCHEDULE_ENABLED', true),
        'schedule_time' => env('BACKUP_SCHEDULE_TIME', '01:00'),
        'prune_time' => env('BACKUP_PRUNE_TIME', '02:15'),
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
    ],

    'audit' => [
        'retention_days' => (int) env('AUDIT_LOG_RETENTION_DAYS', 365),
        'login_history_retention_days' => (int) env('LOGIN_HISTORY_RETENTION_DAYS', 365),
    ],
];
