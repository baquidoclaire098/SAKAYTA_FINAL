
<?php

require_once __DIR__ . '/../includes/functions.php';

require_once __DIR__ . '/../config/storage.php';


// ==========================================
// SECURITY HEADERS
// ==========================================

header('Cache-Control: no-store, private, max-age=0');

header('Pragma: no-cache');

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: DENY');

header('Referrer-Policy: no-referrer');

header("Content-Security-Policy: default-src 'none'; sandbox");


// ==========================================
// ERROR RESPONSE
// ==========================================

function documentError(
    int $status,
    string $message
): void {

    http_response_code($status);

    header('Content-Type: text/plain; charset=UTF-8');

    exit($message);

}


// ==========================================
// ALLOW GET REQUEST ONLY
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    documentError(
        405,
        'Method not allowed.'
    );

}


// ==========================================
// AUTHENTICATION
// ==========================================

restore_remembered_login();

$user = current_user();

if (!$user) {

    documentError(
        401,
        'Please log in to access this document.'
    );

}

if ($user['role'] !== 'admin') {

    documentError(
        403,
        'You are not authorized to access this document.'
    );

}

$pdo = db();


// ==========================================
// VERIFY ACTIVE ADMIN ACCOUNT
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        user_id,
        role,
        account_status

    FROM users

    WHERE user_id = ?

    LIMIT 1
");

$stmt->execute([
    (int) $user['user_id']
]);

$admin = $stmt->fetch();

if (
    !$admin ||
    $admin['role'] !== 'admin' ||
    $admin['account_status'] !== 'active'
) {

    documentError(
        403,
        'Administrator access is required.'
    );

}


// ==========================================
// VALIDATE REQUEST PARAMETERS
// ==========================================

$verificationId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

$documentType = $_GET['type'] ?? '';

if (!$verificationId || $verificationId < 1) {

    documentError(
        400,
        'Invalid verification ID.'
    );

}

if (
    !is_string($documentType) ||
    !in_array(
        $documentType,
        ['license', 'authorization'],
        true
    )
) {

    documentError(
        400,
        'Invalid document type.'
    );

}


// ==========================================
// RETRIEVE VERIFICATION DOCUMENT
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        verification_id,
        driver_id,
        license_document,
        authorization_document

    FROM driver_vehicle_verifications

    WHERE verification_id = ?

    LIMIT 1
");

$stmt->execute([
    $verificationId
]);

$verification = $stmt->fetch();

if (!$verification) {

    documentError(
        404,
        'Driver verification record not found.'
    );

}


// ==========================================
// SELECT REQUESTED DOCUMENT
// ==========================================

if ($documentType === 'license') {

    $storedFile = $verification['license_document'];

    $documentName = 'drivers-license';

} else {

    $storedFile = $verification['authorization_document'];

    $documentName = 'vehicle-authorization';

}

if (
    !is_string($storedFile) ||
    trim($storedFile) === ''
) {

    documentError(
        404,
        'No document was uploaded.'
    );

}


// ==========================================
// VALIDATE STORED FILE NAME
// ==========================================

$fileName = basename($storedFile);

if (
    $storedFile !== $fileName ||
    !preg_match(
        '/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|pdf)$/i',
        $fileName
    )
) {

    documentError(
        403,
        'Invalid document file.'
    );

}


// ==========================================
// VERIFY PRIVATE STORAGE DIRECTORY
// ==========================================

$storageDirectory = realpath(
    DRIVER_VERIFICATION_PATH
);

if (
    $storageDirectory === false ||
    !is_dir($storageDirectory)
) {

    documentError(
        500,
        'Document storage is unavailable.'
    );

}


// ==========================================
// RESOLVE DOCUMENT PATH
// ==========================================

$filePath = realpath(
    $storageDirectory .
    DIRECTORY_SEPARATOR .
    $fileName
);

if ($filePath === false) {

    documentError(
        404,
        'Document file not found.'
    );

}


// ==========================================
// PREVENT DIRECTORY TRAVERSAL
// ==========================================

$allowedDirectory =
    rtrim(
        $storageDirectory,
        DIRECTORY_SEPARATOR
    ) . DIRECTORY_SEPARATOR;

if (DIRECTORY_SEPARATOR === '\\') {

    $insideStorage = str_starts_with(
        strtolower($filePath),
        strtolower($allowedDirectory)
    );

} else {

    $insideStorage = str_starts_with(
        $filePath,
        $allowedDirectory
    );

}

if (!$insideStorage) {

    documentError(
        403,
        'Document access denied.'
    );

}

if (
    !is_file($filePath) ||
    !is_readable($filePath)
) {

    documentError(
        404,
        'Document is unavailable.'
    );

}


// ==========================================
// VALIDATE FILE SIZE
// ==========================================

$fileSize = filesize($filePath);

if (
    $fileSize === false ||
    $fileSize <= 0 ||
    $fileSize > MAX_VERIFICATION_FILE_SIZE
) {

    documentError(
        403,
        'Invalid document size.'
    );

}


// ==========================================
// VALIDATE ACTUAL FILE TYPE
// ==========================================

$finfo = new finfo(FILEINFO_MIME_TYPE);

$mimeType = $finfo->file($filePath);

$allowedTypes = [

    'image/jpeg' => 'jpg',

    'image/png' => 'png',

    'application/pdf' => 'pdf'

];

if (
    !is_string($mimeType) ||
    !array_key_exists(
        $mimeType,
        $allowedTypes
    )
) {

    documentError(
        403,
        'Unsupported document format.'
    );

}

$extension = $allowedTypes[$mimeType];


// ==========================================
// GENERATE SAFE DOCUMENT NAME
// ==========================================

$downloadName =
    $documentName .
    '-DV-' .
    str_pad(
        (string) $verificationId,
        5,
        '0',
        STR_PAD_LEFT
    ) .
    '.' .
    $extension;


// ==========================================
// RECORD ADMIN DOCUMENT ACCESS
// ==========================================

try {

    log_activity(

        (int) $admin['user_id'],

        'verification_document_access',

        'Accessed ' .
        $documentType .
        ' document for verification #' .
        $verificationId

    );

} catch (Throwable $exception) {

    error_log(
        'SAKAYTA document access logging failed.'
    );

    documentError(
        500,
        'Document access could not be recorded.'
    );

}


// ==========================================
// DOCUMENT DISPLAY MODE
// ==========================================

$download = ($_GET['download'] ?? '') === '1';


// PDF files are downloaded instead of
// being rendered inside the website.

$disposition = (
    $download ||
    $mimeType === 'application/pdf'
)
    ? 'attachment'
    : 'inline';


// ==========================================
// RELEASE SESSION LOCK
// ==========================================

if (session_status() === PHP_SESSION_ACTIVE) {

    session_write_close();

}


// ==========================================
// CLEAR OUTPUT BUFFER
// ==========================================

while (ob_get_level() > 0) {

    ob_end_clean();

}


// ==========================================
// SEND DOCUMENT
// ==========================================

header('Content-Type: ' . $mimeType);

header('Content-Length: ' . $fileSize);

header(
    'Content-Disposition: ' .
    $disposition .
    '; filename="' .
    $downloadName .
    '"'
);

readfile($filePath);

exit;
