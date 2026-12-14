<?php

return [
    // Privacy Notice: show the "Draft" label until Barangay Calayo approves the text, then set this to false.
    'privacy_notice_draft' => (bool) env('PRIVACY_NOTICE_DRAFT', true),

    // Sign out after this many minutes without real activity, and warn this many minutes before.
    'idle_minutes' => (int) env('IDLE_SIGN_OUT_MINUTES', 30),
    'idle_warning_minutes' => 2,

    // Failed sign-ins allowed from one IP address, for any email, in each window. The barangay hall may share one
    // IP address, so this is far above normal typing mistakes; the 5-per-minute limit per email stays as well.
    'login_ip_max_failures' => 30,
    'login_ip_window_minutes' => 10,
];
