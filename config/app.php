<?php

/**
 * ---------------------------------------------------------------
 * Configuration centralisée de l'application
 * ---------------------------------------------------------------
 *
 * Tous les paramètres de l'application sont définis ici :
 * base de données, JWT, CORS, etc.
 *
 * Les valeurs peuvent être surchargées via les variables d'environnement.
 */

// --- Configuration JWT ---
$jwtSecret = getenv('JWT_SECRET') ?: '';

if ($jwtSecret === '') {
    // Chemin du fichier contenant la clé secrète JWT
    $secretPath = dirname(__DIR__) . '/storage/jwt-secret.key';
    $secretDirectory = dirname($secretPath);

    // Tenter de lire la clé depuis le fichier
    if (is_readable($secretPath)) {
        $jwtSecret = trim((string) file_get_contents($secretPath));
    }

    // Si pas de clé, en générer une nouvelle et la sauvegarder
    if ($jwtSecret === '' && is_dir($secretDirectory) && is_writable($secretDirectory)) {
        $jwtSecret = bin2hex(random_bytes(32));
        if (file_put_contents($secretPath, $jwtSecret . PHP_EOL, LOCK_EX) !== false) {
            @chmod($secretPath, 0640);
        }
    }

    // Sécurité : ne jamais utiliser une clé déterministe ou prévisible.
    // Si aucune clé n'est disponible, l'application refuse de démarrer.
    if ($jwtSecret === '') {
        $message = 'JWT_SECRET introuvable. Définissez la variable d\'environnement JWT_SECRET '
                 . 'ou assurez-vous que storage/jwt-secret.key existe et est lisible.';
        error_log($message);
        throw new RuntimeException($message);
    }
}

return [
    // --- Base de données  en local---
    'db' => [
        'host'     => getenv('DB_HOST') ?: 'localhost',
        'dbname'   => getenv('DB_NAME') ?: 'etn_database',
        'userword' => getenv('DB_PASSWORD') ?: '',
        'charname' => getenv('DB_USER') ?: 'root',
        'passset'  => getenv('DB_CHARSET') ?: 'utf8mb4',
    ],
    
    // --- Base de données en prod ---
    // 'db' => [
    //     'host'     => getenv('DB_HOST') ?: 'localhost',
    //     'dbname'   => getenv('DB_NAME') ?: 'bambaray_orientation',
    //     'username' => getenv('DB_USER') ?: 'bambaray_bambaray',
    //     'password' => getenv('DB_PASSWORD') ?: ')t%Bf@QAJ40!kHBu',
    //     'charset'  => getenv('DB_CHARSET') ?: 'utf8mb4',
    // ],

    // --- JWT ---
    'jwt' => [
        'secret'      => $jwtSecret,
        'expiration'  => 60 * 60 * 8, // 8 heures
        'algorithme'  => 'HS256',
    ],

    // --- CORS ---
    'cors' => [
        'origines_autorisees' => array_filter(array_map('trim', explode(',',
            getenv('ALLOWED_ORIGINS') ?: 'http://localhost:3000,https://drse.bambaray.mg'
        ))),
        'methodes_autorisees'  => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
        'entetes_autorisees'   => 'Content-Type, Authorization, X-Requested-With',
    ],

    // --- Application ---
    'app' => [
        'debug' => (getenv('APP_DEBUG') ?: '') === 'true',
        'env'   => getenv('APP_ENV') ?: 'production',
        'nom'   => 'Espace de Travail Numérique',
    ],
];
