<?php

return [
    // Typeface for the text SmartBarangay writes onto certificates (one of App\Support\CertificateTypography::TYPEFACES).
    // "serif" is the formal default; "sans" is the typeface used before the formal certificates.
    'typeface' => env('CERTIFICATE_TYPEFACE', 'serif'),
];
