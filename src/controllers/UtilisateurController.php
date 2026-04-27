<?php

require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../middlewares/AuthMiddleware.php';

class UtilisateurController {
    public function getAll() {
        AuthMiddleware::handle();
        $users = User::getAll();
        Response::json($users);
    }

    public function getById($id) {
        AuthMiddleware::handle();
        $user = User::findById((int)$id);
        if (!$user) {
            Response::json(['message' => 'Utilisateur non trouvé'], 404);
        }
        Response::json($user);
    }

    public function create() {
        AuthMiddleware::handle(); // Devrait vérifier si admin
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['matricule']) || !isset($input['nom']) || !isset($input['mot_de_passe'])) {
            Response::json(['message' => 'Données incomplètes'], 400);
        }

        if (User::findByMatricule($input['matricule'])) {
            Response::json(['message' => 'Ce matricule est déjà utilisé'], 409);
        }

        try {
            $user = User::create($input);
            Response::json($user, 201);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la création', 'error' => $e->getMessage()], 500);
        }
    }

    public function update($id) {
        AuthMiddleware::handle();
        $input = json_decode(file_get_contents('php://input'), true);
        
        try {
            $user = User::update((int)$id, $input);
            if (!$user) {
                Response::json(['message' => 'Utilisateur non trouvé'], 404);
            }
            Response::json($user);
        } catch (Exception $e) {
            Response::json(['message' => 'Erreur lors de la mise à jour', 'error' => $e->getMessage()], 500);
        }
    }

    public function remove($id) {
        AuthMiddleware::handle();
        if (User::delete((int)$id)) {
            Response::json(['message' => 'Utilisateur supprimé avec succès']);
        } else {
            Response::json(['message' => 'Erreur lors de la suppression'], 500);
        }
    }

    public function getImage($id) {
        AuthMiddleware::handle();
        $user = User::findById((int)$id);
        Response::json(['image' => $user['image'] ?? null]);
    }

    public function resetPassword($id) {
        AuthMiddleware::handle();
        $input = json_decode(file_get_contents('php://input'), true);
        if (!isset($input['mot_de_passe'])) {
            Response::json(['message' => 'Nouveau mot de passe requis'], 400);
        }

        if (User::resetPassword((int)$id, $input['mot_de_passe'])) {
            Response::json(['message' => 'Mot de passe réinitialisé']);
        } else {
            Response::json(['message' => 'Erreur lors de la réinitialisation'], 500);
        }
    }

    public function toggleStatus($id) {
        AuthMiddleware::handle();
        $newStatus = User::toggleStatus((int)$id);
        Response::json([
            'message' => 'Statut mis à jour',
            'compte_actif' => (bool)$newStatus
        ]);
    }
}
