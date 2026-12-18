
<?php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

date_default_timezone_set('Asia/Manila');

// ==========================================
// JSON RESPONSE
// ==========================================

function geocodeResponse(
    bool $success,
    string $message,
    array $data = [],
    int $httpCode = 200
): void {
    http_response_code($httpCode);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

// ==========================================
// REQUEST METHOD
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    geocodeResponse(false, 'Invalid request method.', [], 405);
}

// ==========================================
// PASSENGER ACCESS
// ==========================================

require_role('passenger');

// ==========================================
// VALIDATE COORDINATES
// ==========================================

$latitude = filter_input(INPUT_GET, 'lat', FILTER_VALIDATE_FLOAT);
$longitude = filter_input(INPUT_GET, 'lng', FILTER_VALIDATE_FLOAT);

if (
    $latitude === false ||
    $longitude === false ||
    $latitude === null ||
    $longitude === null
) {
    geocodeResponse(false, 'Invalid coordinates.', [], 400);
}

if (
    $latitude < -90 ||
    $latitude > 90 ||
    $longitude < -180 ||
    $longitude > 180
) {
    geocodeResponse(false, 'Coordinates are out of range.', [], 400);
}

$latitude = (float) $latitude;
$longitude = (float) $longitude;

// ==========================================
// CACHE
// ==========================================

$cacheDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sakayta_photon_cache';

if (!is_dir($cacheDirectory)) {
    @mkdir($cacheDirectory, 0755, true);
}

$cacheKey = hash(
    'sha256',
    number_format($latitude, 6, '.', '') . ',' .
    number_format($longitude, 6, '.', '')
);

$cacheFile = $cacheDirectory . DIRECTORY_SEPARATOR . $cacheKey . '.json';

$cacheLifetime = 43200; // 12 hours

if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $cacheLifetime) {
    $cachedData = json_decode(file_get_contents($cacheFile), true);

    if (
        is_array($cachedData) &&
        isset($cachedData['address']) &&
        is_string($cachedData['address'])
    ) {
        geocodeResponse(
            true,
            'Address retrieved from cache.',
            [
                'address' => $cachedData['address'],
                'latitude' => $latitude,
                'longitude' => $longitude,
                'cached' => true
            ]
        );
    }
}

// ==========================================
// PHOTON REVERSE GEOCODING
// ==========================================

$query = http_build_query([
    'lat' => $latitude,
    'lon' => $longitude,
    'limit' => 1,
    'lang' => 'en'
]);

$url = 'https://photon.komoot.io/reverse?' . $query;

if (!function_exists('curl_init')) {
    error_log('SAKAYTA Geocoding Error: PHP cURL extension is not enabled.');

    geocodeResponse(
        false,
        'Address lookup is currently unavailable.',
        [],
        503
    );
}

$ch = curl_init();

curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'User-Agent: SAKAYTA-StudentProject/1.0'
    ]
]);

$response = curl_exec($ch);

$curlError = curl_error($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

if ($response === false || $httpCode !== 200) {
    error_log(
        'SAKAYTA Photon Error: HTTP ' . $httpCode .
        ' | ' . $curlError
    );

    geocodeResponse(
        false,
        'Unable to retrieve the address. Please try again.',
        [],
        503
    );
}

// ==========================================
// DECODE PHOTON RESPONSE
// ==========================================

$result = json_decode($response, true);

if (
    !is_array($result) ||
    !isset($result['features']) ||
    !is_array($result['features']) ||
    empty($result['features'][0]['properties'])
) {
    geocodeResponse(
        false,
        'No address information was found for this location.',
        [],
        404
    );
}

$properties = $result['features'][0]['properties'];

// ==========================================
// BUILD COMPLETE ADDRESS
// ==========================================

$addressParts = [];

$fields = [
    'housenumber',
    'street',
    'name',
    'district',
    'locality',
    'city',
    'county',
    'state',
    'postcode',
    'country'
];

foreach ($fields as $field) {
    if (!isset($properties[$field])) {
        continue;
    }

    $value = trim((string) $properties[$field]);

    if ($value === '') {
        continue;
    }

    // Avoid duplicate address parts.
    $alreadyExists = false;

    foreach ($addressParts as $existingPart) {
        if (mb_strtolower($existingPart) === mb_strtolower($value)) {
            $alreadyExists = true;
            break;
        }
    }

    if (!$alreadyExists) {
        $addressParts[] = $value;
    }
}

$address = implode(', ', $addressParts);

// Fallback if Photon returns a feature without usable address fields.
if ($address === '') {
    geocodeResponse(
        false,
        'No readable address was found. Please select another map location.',
        [],
        404
    );
}

// ==========================================
// SAVE CACHE
// ==========================================

$cacheData = [
    'address' => $address,
    'created_at' => time()
];

@file_put_contents(
    $cacheFile,
    json_encode($cacheData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    LOCK_EX
);

// ==========================================
// SUCCESS RESPONSE
// ==========================================

geocodeResponse(
    true,
    'Pickup address retrieved successfully.',
    [
        'address' => $address,
        'latitude' => $latitude,
        'longitude' => $longitude,
        'cached' => false
    ]
);
