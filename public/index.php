<?php

$config = require __DIR__ . '/../src/config/database.php';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = $config['allowed_origins'] ?? [];

if ($origin && in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header("Vary: Origin");
}

header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

// Gérer les requêtes OPTIONS (Pre-flight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if ($origin && !in_array($origin, $allowedOrigins, true)) {
        http_response_code(403);
        exit;
    }

    http_response_code(200);
    exit;
}

// Autoload (simplifié pour ce projet)
require_once __DIR__ . '/../src/core/Response.php';
require_once __DIR__ . '/../src/core/Router.php';
require_once __DIR__ . '/../src/controllers/AuthController.php';
require_once __DIR__ . '/../src/controllers/UtilisateurController.php';
require_once __DIR__ . '/../src/controllers/ActiviteController.php';

$router = new Router();

// Routes Auth
$router->add('POST', '/api/login', [AuthController::class, 'login']);
$router->add('GET', '/api/me', [AuthController::class, 'me']);
$router->add('POST', '/api/logout', [AuthController::class, 'logout']);

// Routes Profils (Utilisateurs)
$router->add('GET', '/api/profils', [UtilisateurController::class, 'getAll']);
$router->add('GET', '/api/profils/{id}', [UtilisateurController::class, 'getById']);
$router->add('POST', '/api/profils', [UtilisateurController::class, 'create']);
$router->add('PUT', '/api/profils/{id}', [UtilisateurController::class, 'update']);
$router->add('DELETE', '/api/profils/{id}', [UtilisateurController::class, 'remove']);
$router->add('GET', '/api/profils/{id}/image', [UtilisateurController::class, 'getImage']);
$router->add('POST', '/api/profils/{id}/reset-password', [UtilisateurController::class, 'resetPassword']);
$router->add('POST', '/api/profils/{id}/toggle-status', [UtilisateurController::class, 'toggleStatus']);

// Routes Activités
$router->add('GET', '/api/activites', [ActiviteController::class, 'getAll']);
$router->add('GET', '/api/activites/{id}', [ActiviteController::class, 'getById']);
$router->add('GET', '/api/activites/search/{keyword}', [ActiviteController::class, 'search']);
$router->add('POST', '/api/activites', [ActiviteController::class, 'create']);
$router->add('PUT', '/api/activites/{id}', [ActiviteController::class, 'update']);
$router->add('DELETE', '/api/activites/{id}', [ActiviteController::class, 'remove']);

$router->dispatch();
