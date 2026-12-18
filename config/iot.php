<?php

// Settings ng IoT scanner at API.
return [
    // I-enable lang pagkatapos ma-test ang migration at server setup.
    'enabled' => env('IOT_API_ENABLED', false),
    'ip_requests_per_minute' => 60,
    'device_requests_per_minute' => 30,

    // Takbo ng verification result (modal sa website, LEDs at OLED ng scanner). Para lang sa display: hindi nito
    // pinapahaba ang validity ng ticket o ang check-in evidence.
    'result' => [
        // Ganito katagal may oras ang bukas na session ni admin para makuha ang bagong scan.
        'pickup_seconds' => 5,
        // Bawat poll ni admin habang bukas ang result modal ay nagdadagdag ng ganito sa review lease.
        'review_lease_seconds' => 10,
        // Pinakamatagal na hawak ng hardware ang isang result, na-review man o hindi.
        'max_hold_seconds' => 120,
        // Gaano katagal ipinapakita ng scanner ang result kapag walang admin na nagre-review (pareho ang value sa
        // firmware).
        'standalone_seconds' => 15,
        // Gaano katagal ipinapakita ng scanner ang na-record na check-in bago bumalik sa Ready.
        'recorded_seconds' => 4,
    ],
];
