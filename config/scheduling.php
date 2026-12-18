<?php

// Settings ng booking ng schedules.
return [
    // Puwedeng mag-book ang residents ng slots mula ngayon hanggang ganitong bilang ng araw (Manila dates).
    'max_days_ahead' => (int) env('SCHEDULING_MAX_DAYS_AHEAD', 60),
];
