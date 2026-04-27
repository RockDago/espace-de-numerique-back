<?php

$jwtSecret = getenv('JWT_SECRET') ?: '';

if ($jwtSecret === '') {
    $secretPath = dirname(__DIR__, 2) . '/storage/jwt-secret.key';
    $secretDirectory = dirname($secretPath);

    if (is_readable($secretPath)) {
        $jwtSecret = trim((string)file_get_contents($secretPath));
    }

    if ($jwtSecret === '') {
        if (!is_dir($secretDirectory) && !mkdir($secretDirectory, 0750, true)) {
            throw new RuntimeException('JWT_SECRET is missing and local secret directory cannot be created.');
        }

        if (!is_writable($secretDirectory)) {
            throw new RuntimeException('JWT_SECRET is missing and local secret directory is not writable.');
        }

        $jwtSecret = bin2hex(random_bytes(32));

        if (file_put_contents($secretPath, $jwtSecret . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('JWT_SECRET is missing and local secret cannot be saved.');
        }

        @chmod($secretPath, 0640);
    }
}

// return [
//     'host' => getenv('DB_HOST') ?: 'localhost',
//     'dbname' => getenv('DB_NAME') ?: 'etn_database',
//     'username' => getenv('DB_USER') ?: 'root',
//     'password' => getenv('DB_PASSWORD') ?: '',
//     'charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
//     'jwt_secret' => $jwtSecret,
//     'allowed_origins' => array_filter(array_map('trim', explode(',', getenv('ALLOWED_ORIGINS') ?: 'http://localhost:3000,https://drse.bambaray.mg'))),
// ];

return [
    'host' => getenv('DB_HOST') ?: 'localhost',
    'dbname' => getenv('DB_NAME') ?: 'bambaray_orientation',
    'username' => getenv('DB_USER') ?: 'bambaray_bambaray',
    'password' => getenv('DB_PASSWORD') ?: ')t%Bf@QAJ40!kHBu',
    'charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
    'jwt_secret' => $jwtSecret,
    'allowed_origins' => array_filter(array_map('trim', explode(',', getenv('ALLOWED_ORIGINS') ?: 'http://localhost:3000,https://drse.bambaray.mg'))),
];
