<?php

// Settings ng accounts: privacy notice, idle sign-out at sign-in limits.
return [
    // Privacy Notice: ipakita ang "Draft" label hangga't hindi pa aprubado ng Barangay Calayo ang text, tapos gawing
    // false.
    'privacy_notice_draft' => (bool) env('PRIVACY_NOTICE_DRAFT', true),

    // Mag-sign out pagkatapos ng ganitong minutes na walang totoong activity, at mag-warning ilang minutes bago.
    'idle_minutes' => (int) env('IDLE_SIGN_OUT_MINUTES', 30),
    'idle_warning_minutes' => 2,

    // Bilang ng bigong sign-in mula sa isang IP address, kahit anong email, sa bawat window. Puwedeng iisang IP lang
    // ang barangay hall, kaya mataas ito kumpara sa normal na typo; nandiyan pa rin ang 5 bawat minuto bawat email.
    'login_ip_max_failures' => 30,
    'login_ip_window_minutes' => 10,
];
