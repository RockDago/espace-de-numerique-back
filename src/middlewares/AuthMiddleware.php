<?php

require_once __DIR__ . '/../core/Jwt.php';
require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../models/User.php';

class AuthMiddleware {
    private static function getHeaders(): array {
        if (function_exists('getallheaders')) {
            return array_change_key_case(getallheaders(), CASE_LOWER);
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    public static function handle(): array {
        $headers = self::getHeaders();
        $authHeader = $headers['authorization'] ?? '';

        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            Response::json(['message' => 'Token Bearer manquant'], 401);
            exit;
        }

        $token = trim(substr($authHeader, 7));
        if (empty($token)) {
            Response::json(['message' => 'Token vide'], 401);
            exit;
        }

        $config = require __DIR__ . '/../config/database.php';

        try {
            $payload = Jwt::decode($token, $config['jwt_secret']);
            $user = User::findById((int)$payload['sub']);

            if (!$user) {
                Response::json(['message' => 'Utilisateur introuvable'], 401);
                exit;
            }

            if (isset($user['compte_actif']) && !$user['compte_actif']) {
                Response::json(['message' => 'Compte desactive'], 403);
                exit;
            }

            return $user;
        } catch (Exception $e) {
            Response::json(['message' => 'Token invalide'], 401);
            exit;
        }
    }

    public static function requireRole(array $roles): array {
        $user = self::handle();

        if (!in_array($user['role'] ?? '', $roles, true)) {
            Response::json(['message' => 'Acces refuse'], 403);
            exit;
        }

        return $user;
    }

    public static function requireAdmin(): array {
        return self::requireRole(['Administrateur']);
    }
}
