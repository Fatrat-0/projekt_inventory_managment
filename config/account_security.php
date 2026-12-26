<?php

return [
    'mail_brand' => 'Készletkezelő',
    'action_expire_minutes' => 60,
    'recovery_retry_seconds' => 60,
    'recovery_pending_seconds' => 300,
    // Transition applies only to explicitly grandfathered accounts, never new invitations.
    'email_policy' => env('ACCOUNT_EMAIL_POLICY', 'transition'),
    // Override named per-minute budgets here; thresholds must be measured for shared terminals/NAT.
    'limits' => [],
    'login_global' => env('AUTH_LOGIN_GLOBAL_PER_MINUTE', 1000),
];
