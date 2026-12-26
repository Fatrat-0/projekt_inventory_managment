<?php

return [
    // Explicit opt-in only: migrations and deployment never require enrollment by themselves.
    'required_roles' => array_values(array_filter(array_map('trim', explode(',', (string) env('MFA_REQUIRED_ROLES', ''))))),
    'issuer' => 'Készletkezelő',
    'challenge_seconds' => 300,
    'enrollment_seconds' => 300,
    'session_seconds' => 43200,
    'window_steps' => 1,
    'limits' => ['factor' => 5, 'setup' => 5, 'sensitive' => 5, 'admin' => 3, 'source' => 120],
    'recovery_drill_at' => env('MFA_RECOVERY_DRILL_AT'),
    'emergency_enabled' => (bool) env('MFA_EMERGENCY_ENABLED', false),
];
