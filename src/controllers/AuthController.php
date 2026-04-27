<?php

require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../core/Jwt.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../middlewares/AuthMiddleware.php';

class AuthController {
    public function login() {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['matricule']) || !isset($input['mot_de_passe'])) {
            Response::json(['message' => 'Matricule et mot de passe requis'], 400);
        }

        $user = User::findByMatricule($input['matricule']);

        if (!$user) {
            Response::json(['message' => 'Identifiant ou mot de passe incorrect'], 401);
        }

        if (!password_verify($input['mot_de_passe'], $user['mot_de_passe'])) {
            Response::json(['message' => 'Identifiant ou mot de passe incorrect'], 401);
        }

        if (($user['role'] ?? '') === 'Personnel') {
            Response::json(['message' => 'Ce profil ne dispose pas d\'un acces applicatif'], 403);
        }

        if (!$user['compte_actif']) {
            Response::json(['message' => 'Votre compte est désactivé. Veuillez contacter l\'administrateur.'], 403);
        }

        $config = require __DIR__ . '/../config/database.php';
        
        $payload = [
            'sub' => $user['id'],
            'matricule' => $user['matricule'],
            'role' => $user['role'],
            'iat' => time(),
            'exp' => time() + (60 * 60 * 8) // 8 heures
        ];

        $token = Jwt::encode($payload, $config['jwt_secret']);

        // Ne pas renvoyer le mot de passe
        unset($user['mot_de_passe']);
        unset($user['image']);

        Response::json([
            'profil' => $user,
            'token' => $token
        ]);
    }

    public function me() {
        $user = AuthMiddleware::handle();
        Response::json($user);
    }

    public function logout() {
        // Le logout côté serveur est souvent juste un succès (le client supprime le token)
        Response::json(['message' => 'Déconnecté avec succès']);
    }
}
