<?php

return [
    // Optional. When set, every fired and recovered alert is also POSTed here as JSON.
    'alert_webhook_url' => env('OBSERVE_ALERT_WEBHOOK_URL'),

    // Retention in days, enforced by `php artisan observe:prune`.
    'retention' => [
        'metric_samples_days' => (int) env('OBSERVE_RETAIN_SAMPLES_DAYS', 30),
        'issue_buckets_days' => (int) env('OBSERVE_RETAIN_BUCKETS_DAYS', 90),
        'alert_events_days' => (int) env('OBSERVE_RETAIN_ALERTS_DAYS', 90),
    ],

    // Requests per minute allowed per ingest token.
    'ingest_rate_limit' => (int) env('OBSERVE_INGEST_RATE_LIMIT', 600),

    // Password for the seeded demo users. Leave empty to have the seeder generate one and print it.
    'demo_password' => env('OBSERVE_DEMO_PASSWORD'),
];
