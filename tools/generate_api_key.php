<?php

// ==========================================
// ALLOW COMMAND LINE ACCESS ONLY
// ==========================================

if (PHP_SAPI !== 'cli') {

    http_response_code(403);

    exit('Access denied.');

}

require_once __DIR__ . '/../config/database.php';


// ==========================================
// API KEY GENERATOR
// ==========================================

echo PHP_EOL;
echo "==========================================" . PHP_EOL;
echo "       SAKAYTA API KEY GENERATOR          " . PHP_EOL;
echo "==========================================" . PHP_EOL;
echo PHP_EOL;

try {

    $pdo = Database::getInstance()->getConnection();


    // ENTER ADMIN EMAIL

    echo "Enter administrator email: ";

    $email = strtolower(trim(fgets(STDIN)));


    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        exit("Invalid email address." . PHP_EOL);

    }


    // FIND ACTIVE ADMIN ACCOUNT

    $stmt = $pdo->prepare("
        SELECT
            user_id,
            full_name,
            email,
            role,
            account_status
        FROM users
        WHERE email = ?
          AND role = 'admin'
          AND account_status = 'active'
        LIMIT 1
    ");

    $stmt->execute([$email]);

    $admin = $stmt->fetch();


    if (!$admin) {

        exit(
            "Active administrator account not found."
            . PHP_EOL
        );

    }


    // ENTER API KEY NAME

    echo "Enter API key name: ";

    $keyName = trim(fgets(STDIN));


    if ($keyName === '') {

        $keyName = 'SAKAYTA External API';

    }


    if (strlen($keyName) > 100) {

        exit("API key name is too long." . PHP_EOL);

    }


    // GENERATE SECURE RANDOM API KEY

    $apiKey = 'sakayta_' . bin2hex(
        random_bytes(32)
    );


    // HASH API KEY

    $keyHash = hash(
        'sha256',
        $apiKey
    );


    // SET EXPIRATION DATE

    $expiresAt = (
        new DateTimeImmutable(
            'now',
            new DateTimeZone('Asia/Manila')
        )
    )->modify('+30 days')
     ->format('Y-m-d H:i:s');


    // SAVE HASHED API KEY

    $stmt = $pdo->prepare("
        INSERT INTO api_keys (
            user_id,
            key_name,
            key_hash,
            is_active,
            expires_at
        )
        VALUES (?, ?, ?, 1, ?)
    ");

    $stmt->execute([

        $admin['user_id'],

        $keyName,

        $keyHash,

        $expiresAt

    ]);


    $apiKeyId = (int) $pdo->lastInsertId();


    // DISPLAY GENERATED API KEY

    echo PHP_EOL;

    echo "==========================================" . PHP_EOL;
    echo "     API KEY GENERATED SUCCESSFULLY       " . PHP_EOL;
    echo "==========================================" . PHP_EOL;

    echo PHP_EOL;

    echo "API Key ID : " . $apiKeyId . PHP_EOL;

    echo "Owner      : " . $admin['full_name'] . PHP_EOL;

    echo "Key Name   : " . $keyName . PHP_EOL;

    echo "Expires At : " . $expiresAt . PHP_EOL;

    echo "Status     : Active" . PHP_EOL;

    echo PHP_EOL;

    echo "YOUR API KEY:" . PHP_EOL;

    echo $apiKey . PHP_EOL;

    echo PHP_EOL;

    echo "IMPORTANT:" . PHP_EOL;

    echo "Save this API key in a secure location." . PHP_EOL;

    echo "The original key will not be displayed again." . PHP_EOL;

    echo "Do not share or commit it to GitHub." . PHP_EOL;

    echo PHP_EOL;

} catch (Throwable $e) {

    error_log($e->getMessage());

    echo PHP_EOL;

    echo "Failed to generate API key." . PHP_EOL;

    exit(1);

}
