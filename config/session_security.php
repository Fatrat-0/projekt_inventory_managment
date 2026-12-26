<?php

return [
    'roles' => [
        'admin' => ['idle_seconds' => 900, 'absolute_seconds' => 28800],
        'manager' => ['idle_seconds' => 1800, 'absolute_seconds' => 43200],
        'worker' => ['idle_seconds' => 3600, 'absolute_seconds' => 43200],
    ],
    'idle_warning_seconds' => 120,
    'absolute_warning_seconds' => 300,
    'restricted_seconds' => 300,
    'activity_interval_seconds' => 60,
    'status_interval_seconds' => 60,
];
