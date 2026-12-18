<?php

// Trusted proxies ng hosting.
return [
    // Mga verified na address lang ng provider; walang pinagkakatiwalaang proxy sa direktang connection.
    'proxies' => array_values(array_filter(array_map('trim', explode(',', env('TRUSTED_PROXIES', ''))),
        static fn (string $address): bool => filter_var(explode('/', $address)[0], FILTER_VALIDATE_IP) !== false)),
];
