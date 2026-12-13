<?php

return [
    'agent_api_key' => env('AGENT_API_KEY'),
    'retention_days' => (int) env('PC_MONITOR_RETENTION_DAYS', 15),
    'default_agent_config' => [
        'agent_name' => '',
        'location' => '',
        'interval_seconds' => 300,
        'slow_interval_seconds' => 900,
        'send_processes' => true,
        'exclude_processes' => [],
    ],
];
