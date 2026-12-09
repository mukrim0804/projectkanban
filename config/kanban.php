<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Fractional Indexing Configuration
    |--------------------------------------------------------------------------
    */
    'position_step' => '1000.0000000000',
    'rebalance_threshold' => '0.0000100000',

    /*
    |--------------------------------------------------------------------------
    | Zero-Auth Sandbox Anti-Spam & Resource Protection
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'move_per_minute' => (int) env('KANBAN_LIMIT_MOVE_PER_MIN', 90),
        'write_per_minute' => (int) env('KANBAN_LIMIT_WRITE_PER_MIN', 30),
        'reset_per_minute' => (int) env('KANBAN_LIMIT_RESET_PER_MIN', 5),
        'reset_per_hour' => (int) env('KANBAN_LIMIT_RESET_PER_HOUR', 25),
    ],

    'reset_cooldown_seconds' => (int) env('KANBAN_RESET_COOLDOWN_SECONDS', 5),
    'max_new_sandboxes_per_ip' => (int) env('KANBAN_MAX_SANDBOXES_PER_IP', 3),
    'ip_sandbox_window_minutes' => (int) env('KANBAN_IP_SANDBOX_WINDOW_MIN', 30),
    'max_issues_per_sandbox' => (int) env('KANBAN_MAX_ISSUES_PER_SANDBOX', 40),
    'sandbox_ttl_hours' => (int) env('KANBAN_SANDBOX_TTL_HOURS', 24),
    'max_active_sandboxes' => (int) env('KANBAN_MAX_ACTIVE_SANDBOXES', 60),
    'allow_header_token' => (bool) env('KANBAN_ALLOW_HEADER_TOKEN', false),
    'portfolio_url' => env('PORTFOLIO_URL', 'https://mukrim.my.id'),
];
