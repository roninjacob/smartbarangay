<?php

return [
    // Typeface for the text SmartBarangay writes onto certificates (one of App\Support\CertificateTypography::TYPEFACES).
    // "serif" is the formal default; "sans" is the typeface used before Prompt 06C.
    'typeface' => env('CERTIFICATE_TYPEFACE', 'serif'),
];
