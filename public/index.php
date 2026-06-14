<?php

/**
 * ===============================================================
 * Espace de Travail Numérique (ETN) - API REST
 * ===============================================================
 *
 * Point d'entrée unique de l'application.
 * Toutes les requêtes HTTP sont routées via ce fichier.
 *
 * @version 2.0.0
 * ===============================================================
 */

// ---------------------------------------------------------------
// 1. Gestion des erreurs
// ---------------------------------------------------------------

/**
 * Capture toutes les exceptions non gérées et retourne
 * une réponse JSON 500 au lieu d'une page d'erreur PHP.
 */
set_exception_handler(function (Throwable $exception): void {
    error_log($exception);

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=UTF-8');
    }

    $config = [];
    if (file_exists(__DIR__ . '/../config/app.php')) {
        $config = require __DIR__ . '/../config/app.php';
    }

    $reponse = ['message' => 'Erreur interne du serveur'];
    if (isset($config['app']['debug']) && $config['app']['debug']) {
        $reponse['error'] = $exception->getMessage();
    }

    http_response_code(500);
    echo json_encode($reponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
});

// ---------------------------------------------------------------
// 2. Autoloader automatique des classes
// ---------------------------------------------------------------

/**
 * Autoloader PSR-0-like : charge automatiquement les classes PHP
 * selon leur nom, en parcourant les dossiers suivants :
 *
 * - src/Core/        → Classes de base (Database, Jwt, Request, etc.)
 * - src/Controllers/ → Contrôleurs de l'API
 * - src/models/      → Modèles de données (User, Activite, etc.)
 * - src/middlewares/  → Middlewares (Auth, Role, Direction)
 * - src/core/        → Classes legacy (Schema, Migration)
 */
spl_autoload_register(function (string $classe): void {
    $repertoires = [
        __DIR__ . '/../src/core/',
        __DIR__ . '/../src/controllers/',
        __DIR__ . '/../src/middlewares/',
        __DIR__ . '/../src/models/',
        __DIR__ . '/../src/',
    ];

    foreach ($repertoires as $repertoire) {
        $fichier = $repertoire . $classe . '.php';
        if (file_exists($fichier)) {
            require_once $fichier;
            return;
        }
    }
});

// ---------------------------------------------------------------
// 3. Configuration CORS (Cross-Origin Resource Sharing)
// ---------------------------------------------------------------

$config = require __DIR__ . '/../config/app.php';

$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
$originesAutorisées = $config['cors']['origines_autorisees'];

// Autoriser l'origine si elle est dans la liste blanche
if ($origine && in_array($origine, $originesAutorisées, true)) {
    header("Access-Control-Allow-Origin: {$origine}");
    header('Vary: Origin');
}

// En-têtes CORS standards
header('Access-Control-Allow-Methods: ' . $config['cors']['methodes_autorisees']);
header('Access-Control-Allow-Headers: ' . $config['cors']['entetes_autorisees']);
header('Content-Type: application/json; charset=UTF-8');

// --- En-têtes de sécurité ---
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()');

// HSTS (uniquement en production)
if (($config['app']['env'] ?? '') === 'production') {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// Content-Security-Policy : restreindre les sources autorisées
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'");

// Répondre rapidement aux requêtes OPTIONS (pre-flight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if ($origine && !in_array($origine, $originesAutorisées, true)) {
        http_response_code(403);
        exit;
    }

    http_response_code(200);
    exit;
}

// ---------------------------------------------------------------
// 4. Initialisation du routeur
// ---------------------------------------------------------------

$routeur = new Router();

// ---------------------------------------------------------------
// 5. Définition des routes
// ---------------------------------------------------------------

// --- Route racine pour testing ---
$routeur->get('/api', function(Request $req) {
    Response::succès(['message' => 'API mandeha tsara', 'version' => '1.0.3']);
});

// --- Authentification ---
$routeur->post('/api/login',   [AuthController::class, 'login']);
$routeur->get('/api/me',       [AuthController::class, 'me']);
$routeur->post('/api/logout',  [AuthController::class, 'logout']);

// --- Profils (Utilisateurs) ---
$routeur->get('/api/profils',              [UtilisateurController::class, 'getAll']);
$routeur->get('/api/profils/{id}',          [UtilisateurController::class, 'getById']);
$routeur->post('/api/profils',             [UtilisateurController::class, 'create']);
$routeur->put('/api/profils/{id}',         [UtilisateurController::class, 'update']);
$routeur->delete('/api/profils/{id}',      [UtilisateurController::class, 'remove']);
$routeur->get('/api/profils/{id}/image',   [UtilisateurController::class, 'getImage']);
$routeur->post('/api/profils/{id}/image',  [UtilisateurController::class, 'uploadImage']);
$routeur->delete('/api/profils/{id}/image', [UtilisateurController::class, 'deleteImage']);
$routeur->post('/api/profils/{id}/reset-password', [UtilisateurController::class, 'resetPassword']);
$routeur->post('/api/profils/{id}/toggle-status',  [UtilisateurController::class, 'toggleStatus']);

// --- Activités ---
$routeur->get('/api/activites',              [ActiviteController::class, 'getAll']);
$routeur->get('/api/activites/{id}',          [ActiviteController::class, 'getById']);
$routeur->get('/api/activites/search/{keyword}', [ActiviteController::class, 'search']);
$routeur->post('/api/activites',             [ActiviteController::class, 'create']);
$routeur->put('/api/activites/{id}',         [ActiviteController::class, 'update']);
$routeur->delete('/api/activites/{id}',      [ActiviteController::class, 'remove']);

// --- Direction courante ---
$routeur->get('/api/directions/current', [DirectionController::class, 'current']);

// --- Superadmin ---
$routeur->get('/api/superadmin/stats',              [SuperAdminController::class, 'stats']);
$routeur->get('/api/superadmin/directions',          [SuperAdminController::class, 'directions']);
$routeur->post('/api/superadmin/directions',         [SuperAdminController::class, 'createDirection']);
$routeur->get('/api/superadmin/directions/{id}',     [SuperAdminController::class, 'direction']);
$routeur->put('/api/superadmin/directions/{id}',     [SuperAdminController::class, 'updateDirection']);
$routeur->patch('/api/superadmin/directions/{id}/status', [SuperAdminController::class, 'directionStatus']);
$routeur->delete('/api/superadmin/directions/{id}',       [SuperAdminController::class, 'deleteDirection']);
$routeur->post('/api/superadmin/directions/{id}/restore', [SuperAdminController::class, 'restoreDirection']);
$routeur->post('/api/superadmin/directions/{id}/admins',  [SuperAdminController::class, 'createAdminForDirection']);
$routeur->get('/api/superadmin/admins',              [SuperAdminController::class, 'admins']);
$routeur->put('/api/superadmin/admins/{id}',         [SuperAdminController::class, 'updateAdmin']);
$routeur->patch('/api/superadmin/admins/{id}/status',  [SuperAdminController::class, 'adminStatus']);
$routeur->delete('/api/superadmin/admins/{id}',       [SuperAdminController::class, 'deleteAdmin']);
$routeur->get('/api/superadmin/profils',             [SuperAdminController::class, 'profils']);
$routeur->get('/api/superadmin/activites',           [SuperAdminController::class, 'activites']);

// ---------------------------------------------------------------
// 6. Dispatch de la requête
// ---------------------------------------------------------------

$requête = new Request();
$routeur->dispatcher($requête);
