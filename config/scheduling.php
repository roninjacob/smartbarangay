<?php

return [
    // Residents can book appointment slots from now until this many days ahead (Philippine dates).
    'max_days_ahead' => (int) env('SCHEDULING_MAX_DAYS_AHEAD', 60),
];
