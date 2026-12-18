
<?php

// ==========================================
// SAKAYTA PRIVATE STORAGE CONFIGURATION
// ==========================================

define(
    'PRIVATE_STORAGE_PATH',
    dirname(__DIR__, 3) .
    DIRECTORY_SEPARATOR .
    'sakayta_private'
);


// DRIVER VERIFICATION DOCUMENTS

define(
    'DRIVER_VERIFICATION_PATH',
    PRIVATE_STORAGE_PATH .
    DIRECTORY_SEPARATOR .
    'driver_verifications'
);


// MAXIMUM DOCUMENT SIZE: 5 MB

define(
    'MAX_VERIFICATION_FILE_SIZE',
    5 * 1024 * 1024
);


// ALLOWED DOCUMENT TYPES

define(
    'ALLOWED_VERIFICATION_TYPES',
    [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf'
    ]
);
