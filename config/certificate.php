<?php

// Settings ng certificate PDF.
return [
    // Typeface ng text na sinusulat ng SmartBarangay sa certificates (isa sa
    // App\Support\CertificateTypography::TYPEFACES). "serif" ang formal na default; "sans" ang dating gamit bago ang
    // formal na certificates.
    'typeface' => env('CERTIFICATE_TYPEFACE', 'serif'),
];
